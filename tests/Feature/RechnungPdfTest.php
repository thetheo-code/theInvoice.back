<?php

use App\Models\Ausgangsrechnung;
use App\Models\Company;
use App\Models\Kontakt;
use App\Models\User;
use App\Services\RechnungPdf;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

const CHROMIUM_PDF = "%PDF-1.4\n1 0 obj\n<</Type /Catalog /Pages 2 0 R>>\nendobj\ntrailer\n<</Size 3\n/Root 1 0 R\n/Info 2 0 R>>\nstartxref\n9\n%%EOF\n";

beforeEach(function () {
    Storage::fake();
    Http::preventStrayRequests();
    $this->company = Company::factory()->create(['firmenname' => 'Meine Firma', 'inhaber_name' => 'Ina Haber']);
    $this->rechnung = Ausgangsrechnung::factory()->create([
        'company_id' => $this->company->id,
        'kontakt_id' => Kontakt::factory()->for($this->company)->create(['firmenname' => 'Müller & Söhne', 'ansprechpartner' => 'Max Müller', 'email' => 'kunde@example.com'])->id,
        'rechnungsnummer' => 'RE2026-007', 'status' => 'versendet', 'netto_betrag' => 1234.5, 'brutto_betrag' => 1469.06,
    ])->refresh();
    $this->rechnung->zeilen()->create(['titel' => 'Beratung <b>', 'menge' => 1.5, 'typ' => 'stunden', 'einzelpreis' => 33.33]);
    Sanctum::actingAs(User::factory()->create(['company_id' => $this->company->id]));
});

it('creates the PDF once and stores it with the invoice', function () {
    Http::fake(['*/chromium/*' => Http::response(CHROMIUM_PDF), '*/factur-x' => Http::sequence()->push('%PDF-1')->push('%PDF-2')]);

    foreach ([1, 2] as $abruf) {
        $this->get(route('ausgangsrechnungen.pdf', $this->rechnung->id))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent('%PDF-1');
    }

    $pfad = $this->rechnung->refresh()->pdf_pfad;
    expect($pfad)->toBe("rechnungen/{$this->company->id}/{$this->rechnung->id}.pdf");
    Storage::assertExists($pfad, '%PDF-1');
    Http::assertSentCount(2); // print and embed, once each
});

it('reports when the PDF service is down and stores nothing', function () {
    Http::fake(['*' => Http::failedConnection()]);

    $this->getJson(route('ausgangsrechnungen.pdf', $this->rechnung->id))->assertStatus(503);
    expect($this->rechnung->refresh()->pdf_pfad)->toBeNull();
});

it('embeds the e-invoice data no matter which template the company uses', function (?string $vorlage) {
    $this->company->forceFill(['rechnung_vorlage' => $vorlage])->save();
    Http::fake(['*/chromium/*' => Http::response(CHROMIUM_PDF), '*/factur-x' => Http::response('%PDF')]);
    $this->get(route('ausgangsrechnungen.pdf', $this->rechnung->id))->assertOk();

    Http::assertSent(function (Request $request) {
        if (! str_ends_with($request->url(), '/factur-x')) {
            return false;
        }
        $felder = collect($request->data())->pluck('contents', 'name');
        $xml = simplexml_load_string($felder['facturxXml']);

        return str_contains($felder['files'], '<pdfaid:part>3</pdfaid:part>') && $felder['facturxConformanceLevel'] === 'EN 16931'
            && (string) $xml->xpath('//rsm:ExchangedDocument/ram:ID')[0] === 'RE2026-007'
            && (string) $xml->xpath('//ram:SpecifiedTradeProduct/ram:Name')[0] === 'Beratung <b>'
            && (string) $xml->xpath('//ram:BuyerTradeParty/ram:Name')[0] === 'Müller & Söhne'
            && (string) $xml->xpath('//ram:GrandTotalAmount')[0] === '1469.06'
            && (string) $xml->xpath('//ram:ApplicableTradeTax/ram:CategoryCode')[0] === 'S';
    });
})->with(['default' => null, 'own template' => '<p>nur Text</p>']);

it('gives the reason for zero percent tax in the e-invoice', function () {
    $this->rechnung->update(['steuersatz' => 0, 'steuer_hinweis' => 'Gemäß § 19 UStG']);
    expect(app(RechnungPdf::class)->xml($this->rechnung))
        ->toContain('<ram:CategoryCode>E</ram:CategoryCode>', '<ram:ExemptionReason>Gemäß § 19 UStG</ram:ExemptionReason>');
});

it('never stores a PDF without the e-invoice data', function () {
    Http::fake(['*/chromium/*' => Http::response(CHROMIUM_PDF), '*/factur-x' => Http::response('', 404)]);
    $this->getJson(route('ausgangsrechnungen.pdf', $this->rechnung->id))->assertStatus(503);
    expect($this->rechnung->refresh()->pdf_pfad)->toBeNull();
});

it('creates no PDF while the company has no tax number', function () {
    $this->company->forceFill(['steuernummer' => null])->save();
    $this->getJson(route('ausgangsrechnungen.pdf', $this->rechnung->id))->assertConflict();
});

it('returns the invoice with contact and lines', function () {
    $this->getJson(route('ausgangsrechnungen.show', $this->rechnung->id))->assertOk()->assertJson(['data' => [
        'id' => $this->rechnung->id, 'rechnungsnummer' => 'RE2026-007', 'status' => 'versendet', 'faelligkeitsdatum' => '2026-12-15',
        'netto_betrag' => 1234.5, 'brutto_betrag' => 1469.06, 'inhaber_name' => 'Ina Haber', 'firmenname' => 'Meine Firma',
        'kontakt' => ['ansprechpartner' => 'Max Müller', 'email' => 'kunde@example.com'],
        'zeilen' => [['titel' => 'Beratung <b>', 'menge' => 1.5, 'typ' => 'stunden', 'einzelpreis' => 33.33, 'gesamt' => 50]],
    ]]);
});

it('shows drafts without a PDF and hides foreign invoices', function () {
    $entwurf = Ausgangsrechnung::factory()->create(['company_id' => $this->company->id]);
    $this->getJson(route('ausgangsrechnungen.show', $entwurf->id))->assertOk()->assertJsonPath('data.status', 'entwurf');
    $this->getJson(route('ausgangsrechnungen.pdf', $entwurf->id))->assertNotFound();

    $fremd = Ausgangsrechnung::factory()->create(['status' => 'versendet']);
    $this->getJson(route('ausgangsrechnungen.show', $fremd->id))->assertNotFound();
    $this->getJson(route('ausgangsrechnungen.pdf', $fremd->id))->assertNotFound();
});

it('fills the default template with escaped and formatted values', function () {
    expect(app(RechnungPdf::class)->html($this->rechnung))
        ->toContain('Meine Firma', 'Müller &amp; Söhne', 'Beratung &lt;b&gt;', '1,5 Std.', "50,00\u{a0}€", "1.234,50\u{a0}€", '01.12.2026')
        ->not->toContain('{{');
});

it('uses the template of the company without running code in it', function () {
    $datei = tempnam(sys_get_temp_dir(), 'vorlage');
    file_put_contents($datei, '<?php echo 1; ?>@php(die())<b>{{rechnung.nummer}}</b>{{ 7*7 }}');
    $this->artisan('rechnung:vorlage', ['company' => $this->company->id, 'datei' => $datei])->assertSuccessful();
    unlink($datei);
    expect(app(RechnungPdf::class)->html($this->rechnung->refresh()))->toBe('<?php echo 1; ?>@php(die())<b>RE2026-007</b>{{ 7*7 }}');

    $this->artisan('rechnung:vorlage', ['company' => $this->company->id])->assertSuccessful();
    expect($this->company->refresh()->rechnung_vorlage)->toBeNull();
});

it('fills lists and conditions and leaves placeholders inside values alone', function () {
    $html = app(RechnungPdf::class)->fuellen(
        '{{#a}}[{{x}}{{firma}}]{{/a}}{{#leer}}nein{{/leer}}{{^leer}}ja{{/leer}}{{^firma}}nein{{/firma}}{{#firma}}!{{/firma}}{{fehlt}}',
        ['a' => [['x' => '{{firma}}'], ['x' => 2]], 'leer' => '', 'firma' => 'F'],
    );
    expect($html)->toBe('[{{firma}}F][2F]ja!');
});
