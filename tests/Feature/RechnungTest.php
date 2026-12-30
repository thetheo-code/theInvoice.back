<?php

use App\Models\Ausgangsrechnung;
use App\Models\Company;
use App\Models\Kontakt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('lists only the invoices of the own company', function () {
    $company = Company::factory()->create();
    $kontakt = Kontakt::factory()->for($company)->create(['firmenname' => 'Acme']);
    $fremd = Kontakt::factory()->create();
    $aus = fn (Kontakt $k, string $nr) => DB::table('ausgangsrechnungen')->insert([
        'company_id' => $k->company_id, 'kontakt_id' => $k->id, 'rechnungsnummer' => $nr,
        'rechnungsdatum' => '2026-12-01', 'leistungsdatum_von' => '2026-12-01', 'faelligkeitsdatum' => '2026-12-15', 'brutto_betrag' => 119.5, 'status' => 'bezahlt',
    ]);
    $aus($kontakt, 'RE-1');
    $aus($fremd, 'RE-2');
    DB::table('eingangsrechnungen')->insert([
        ['company_id' => $company->id, 'kontakt_id' => $kontakt->id, 'betrag' => 50, 'eingangsdatum' => '2026-12-02', 'pdf_pfad' => 'a.pdf'],
        ['company_id' => $fremd->company_id, 'kontakt_id' => $fremd->id, 'betrag' => 60, 'eingangsdatum' => '2026-12-02', 'pdf_pfad' => 'b.pdf'],
    ]);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('ausgangsrechnungen.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rechnungsnummer', 'RE-1')
        ->assertJsonPath('data.0.kontakt', 'Acme')
        ->assertJsonPath('data.0.betrag', 119.5)
        ->assertJsonPath('data.0.status', 'bezahlt');

    $this->getJson(route('eingangsrechnungen.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.betrag', 50)
        ->assertJsonPath('data.0.status', 'offen');

    DB::table('eingangsrechnungen')->update(['zahldatum' => '2026-12-03']);
    $this->getJson(route('eingangsrechnungen.index'))->assertJsonPath('data.0.status', 'bezahlt');
});

it('paginates, searches and filters the invoices', function () {
    $company = Company::factory()->create();
    $acme = Kontakt::factory()->for($company)->create(['firmenname' => 'Acme']);
    $beta = Kontakt::factory()->for($company)->create(['firmenname' => 'Beta']);
    foreach (range(1, 30) as $i) {
        $kontakt = $i === 30 ? $beta : $acme;
        $datum = sprintf('2026-11-%02d', $i);
        DB::table('ausgangsrechnungen')->insert([
            'company_id' => $company->id, 'kontakt_id' => $kontakt->id, 'rechnungsnummer' => sprintf('RE-%03d', $i),
            'rechnungsdatum' => $datum, 'leistungsdatum_von' => $datum, 'faelligkeitsdatum' => $datum, 'brutto_betrag' => $i * 100,
        ]);
        DB::table('eingangsrechnungen')->insert([
            'company_id' => $company->id, 'kontakt_id' => $kontakt->id, 'betrag' => $i * 100, 'eingangsdatum' => $datum, 'pdf_pfad' => 'a.pdf',
        ]);
    }
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    foreach (['ausgangsrechnungen.index', 'eingangsrechnungen.index'] as $route) {
        $total = fn (array $query) => $this->getJson(route($route, $query))->assertOk()->json('meta.total');

        $this->getJson(route($route))->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.0.datum', '2026-11-30');
        $this->getJson(route($route, ['page' => 2]))->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.4.datum', '2026-11-01');
        expect($total(['suche' => 'beta']))->toBe(1)
            ->and($total(['datum_von' => '2026-11-05', 'datum_bis' => '2026-11-10']))->toBe(6)
            ->and($total(['betrag_von' => 900, 'betrag_bis' => 1000.5]))->toBe(2)
            ->and($total(['betrag_bis' => 0]))->toBe(0)
            ->and($total(['suche' => 'acme', 'datum_von' => '2026-11-29']))->toBe(1);
        $this->getJson(route($route, ['datum_von' => '01.11.2026']))->assertUnprocessable();
    }
    $this->getJson(route('ausgangsrechnungen.index', ['suche' => 're-007']))->assertJsonPath('meta.total', 1);
});

function rechnungsdaten(Kontakt $kontakt, array $abweichend = []): array
{
    return [
        'kontakt_id' => $kontakt->id, 'rechnungsnummer' => 'RE2026-007', 'rechnungsdatum' => '2026-12-01',
        'leistungsdatum_von' => '2026-11-01', 'leistungsdatum_bis' => '2026-11-30', 'faelligkeitsdatum' => '2026-12-15',
        'steuersatz' => 19, 'steuer_hinweis' => null, 'notizen' => null,
        'zeilen' => [
            ['titel' => 'Beratung', 'beschreibung' => 'Vor Ort', 'menge' => 1.5, 'typ' => 'stunden', 'einzelpreis' => 33.33],
            ['titel' => 'Anfahrt', 'beschreibung' => null, 'menge' => 1, 'typ' => 'pauschal', 'einzelpreis' => 20],
        ],
        ...$abweichend,
    ];
}

it('creates an invoice with lines, calculates the amounts and advances the number', function () {
    $company = Company::factory()->create();
    $kontakt = Kontakt::factory()->for($company)->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    // 1.5 * 33.33 = 49.995 -> 50.00; client amounts are ignored
    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kontakt, ['brutto_betrag' => 1]))->assertCreated();

    $this->assertDatabaseHas('ausgangsrechnungen', [
        'company_id' => $company->id, 'kontakt_id' => $kontakt->id, 'rechnungsnummer' => 'RE2026-007',
        'netto_betrag' => 70, 'steuer_betrag' => 13.3, 'brutto_betrag' => 83.3, 'status' => 'entwurf',
    ]);
    $this->assertDatabaseCount('zeilen', 2);
    $this->assertDatabaseHas('zeilen', ['titel' => 'Beratung', 'beschreibung' => 'Vor Ort', 'menge' => 1.5, 'einzelpreis' => 33.33]);
    $this->getJson(route('ausgangsrechnungen.vorgaben', ['jahr' => 2026]))->assertOk()->assertJsonPath('rechnungsnummer', 'RE2026-008');
});

it('suggests the next number of the year and the company defaults', function () {
    $company = Company::factory()->create(['zahlungsziel_tage' => 30, 'kleinunternehmer' => true]);
    Ausgangsrechnung::factory()->create(['company_id' => $company->id, 'rechnungsnummer' => 'RE2026-001']);
    Ausgangsrechnung::factory()->create(['rechnungsnummer' => 'RE2026-002']);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));
    $nummer = fn (array $query = []) => $this->getJson(route('ausgangsrechnungen.vorgaben', $query))->assertOk()->json('rechnungsnummer');

    $this->travelTo('2026-12-31 12:00');
    $this->getJson(route('ausgangsrechnungen.vorgaben'))
        ->assertOk()
        ->assertExactJson(['rechnungsnummer' => 'RE2026-002', 'zahlungsziel_tage' => 30, 'kleinunternehmer' => true]);
    $this->travelTo('2027-01-01 12:00');
    expect($nummer())->toBe('RE2027-001')
        ->and($nummer(['jahr' => 2026]))->toBe('RE2026-002');

    foreach (['RE2026-999', 'RE2026-1000'] as $vorhanden) {
        Ausgangsrechnung::factory()->create(['company_id' => $company->id, 'rechnungsnummer' => $vorhanden]);
    }
    expect($nummer(['jahr' => 2026]))->toBe('RE2026-1001');
});

it('rejects invalid invoices', function (array $abweichend, string $feld) {
    $company = Company::factory()->create();
    $kontakt = Kontakt::factory()->for($company)->create();
    Ausgangsrechnung::factory()->create(['company_id' => $company->id, 'rechnungsnummer' => 'RE2026-001']);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kontakt, $abweichend))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($feld);
    $this->assertDatabaseCount('ausgangsrechnungen', 1);
})->with([
    'number in another format' => [['rechnungsnummer' => 'RE-2026-007'], 'rechnungsnummer'],
    'number of another year' => [['rechnungsnummer' => 'RE2025-007'], 'rechnungsnummer'],
    'status that cannot be set on creation' => [['status' => 'bezahlt'], 'status'],
    'taken number' => [['rechnungsnummer' => 'RE2026-001'], 'rechnungsnummer'],
    'due before invoice date' => [['faelligkeitsdatum' => '2026-11-30'], 'faelligkeitsdatum'],
    'service ends before it starts' => [['leistungsdatum_bis' => '2026-10-31'], 'leistungsdatum_bis'],
    'no tax without a reason' => [['steuersatz' => 0], 'steuer_hinweis'],
    'no lines' => [['zeilen' => []], 'zeilen'],
    'line without quantity' => [['zeilen' => [['titel' => 'A', 'menge' => 0, 'typ' => 'anzahl', 'einzelpreis' => 1]]], 'zeilen.0.menge'],
    'total too high' => [['zeilen' => [['titel' => 'A', 'menge' => 999999, 'typ' => 'anzahl', 'einzelpreis' => 99999999]]], 'zeilen'],
]);

it('rejects contacts that are foreign or deleted', function () {
    $company = Company::factory()->create();
    $geloescht = Kontakt::factory()->for($company)->create();
    $geloescht->delete();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    foreach ([Kontakt::factory()->create(), $geloescht] as $kontakt) {
        $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kontakt))->assertJsonValidationErrors('kontakt_id');
    }
});

it('turns a supplier into a customer as well when an invoice is saved', function () {
    $company = Company::factory()->create();
    [$lieferant, $kunde] = [Kontakt::factory()->for($company)->create(['typ' => 'lieferant']), Kontakt::factory()->for($company)->create(['typ' => 'kunde'])];
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($lieferant, ['zeilen' => []]))->assertUnprocessable();
    expect($lieferant->refresh()->typ)->toBe('lieferant');

    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($lieferant))->assertCreated();
    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kunde, ['rechnungsnummer' => 'RE2026-008']))->assertCreated();
    expect($lieferant->refresh()->typ)->toBe('beides')
        ->and($kunde->refresh()->typ)->toBe('kunde');
});

it('issues an invoice right away', function () {
    $company = Company::factory()->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten(Kontakt::factory()->for($company)->create(), ['status' => 'versendet']))->assertCreated();
    $this->assertDatabaseHas('ausgangsrechnungen', ['rechnungsnummer' => 'RE2026-007', 'status' => 'versendet']);
});

it('needs a tax number to issue an invoice, but not for a draft', function () {
    $company = Company::factory()->create(['steuernummer' => null]);
    $kontakt = Kontakt::factory()->for($company)->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kontakt, ['status' => 'versendet']))->assertJsonValidationErrors('status');
    $this->postJson(route('ausgangsrechnungen.store'), rechnungsdaten($kontakt))->assertCreated();
});

it('requires a login to create an invoice', function () {
    $this->postJson(route('ausgangsrechnungen.store'))->assertUnauthorized();
    $this->getJson(route('ausgangsrechnungen.vorgaben'))->assertUnauthorized();
});
