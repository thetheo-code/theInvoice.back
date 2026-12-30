<?php

namespace App\Services;

use App\Models\Ausgangsrechnung;
use App\Models\Zeile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Locale;
use RuntimeException;

/**
 * Turns an invoice into a ZUGFeRD e-invoice: a PDF from the HTML template of the company with the invoice data embedded as XML.
 * The XML never depends on the template, so every template gives a valid e-invoice.
 */
class RechnungPdf
{
    /**
     * The stored PDF of the invoice. The first call creates it; after that it never changes, even if contact or template do.
     */
    public function holen(Ausgangsrechnung $rechnung): string
    {
        $gespeichert = $rechnung->pdf_pfad ? Storage::get($rechnung->pdf_pfad) : null;
        if ($gespeichert !== null) {
            return $gespeichert;
        }

        $pdf = $this->drucken($this->html($rechnung), $this->xml($rechnung));
        $pfad = "rechnungen/{$rechnung->company_id}/{$rechnung->id}.pdf";
        if (! Storage::put($pfad, $pdf)) {
            throw new RuntimeException("PDF {$pfad} could not be stored.");
        }
        $rechnung->update(['pdf_pfad' => $pfad]);

        return $pdf;
    }

    public function html(Ausgangsrechnung $rechnung): string
    {
        return $this->ohneSteuerzeichen($this->fuellen(
            $rechnung->company->rechnung_vorlage ?? file_get_contents(resource_path('vorlagen/standard.html')),
            $this->werte($rechnung),
        ));
    }

    /**
     * The invoice as XML (EN 16931, CII).
     */
    public function xml(Ausgangsrechnung $rechnung): string
    {
        return trim($this->ohneSteuerzeichen(view('erechnung', ['rechnung' => $rechnung])->render()));
    }

    /**
     * Pasted text can carry invisible control characters; neither XML nor PDF/A allows them.
     */
    private function ohneSteuerzeichen(string $text): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
    }

    /**
     * Fill {{name}}, {{#name}}…{{/name}} (list or only if set) and {{^name}}…{{/name}} (only if empty).
     * Companies bring their own templates, so this must never be Blade: Blade would run their PHP. Values are always escaped.
     * shortcut: a section cannot contain another section of the same name, switch to mustache/mustache if that is needed.
     *
     * @param  array<string, mixed>  $werte
     */
    public function fuellen(string $vorlage, array $werte): string
    {
        // one pass only, so that placeholders typed into a value are printed and not filled
        return preg_replace_callback(
            '/\{\{([#^])([\w.]+)\}\}(.*?)\{\{\/\2\}\}|\{\{([\w.]+)\}\}/s',
            function (array $treffer) use ($werte): string {
                if (isset($treffer[4])) {
                    return e(data_get($werte, $treffer[4]));
                }
                [, $art, $name, $inhalt] = $treffer;
                $wert = data_get($werte, $name);
                if ($art === '^' || blank($wert)) {
                    return ($art === '^') === blank($wert) ? $this->fuellen($inhalt, $werte) : '';
                }

                return collect(is_array($wert) && array_is_list($wert) ? $wert : [[]])
                    ->map(fn (array $eintrag) => $this->fuellen($inhalt, [...$werte, ...$eintrag]))
                    ->implode('');
            },
            $vorlage,
        ) ?? throw new RuntimeException('Invoice template could not be filled: '.preg_last_error_msg());
    }

    private function drucken(string $html, string $xml): string
    {
        $gotenberg = Http::baseUrl(config('services.gotenberg.url'))->timeout(30)->connectTimeout(3)->throw();

        $pdf = (clone $gotenberg)
            // PDF/A does not allow the links Chromium writes
            ->attach('files', preg_replace('/(<a\b[^>]*?\s)href\s*=/i', '$1data-href=', $html), 'index.html')
            ->attach('files', file_get_contents(resource_path('vorlagen/figtree.woff2')), 'figtree.woff2')
            ->attach('files', file_get_contents(resource_path('vorlagen/figtree-ext.woff2')), 'figtree-ext.woff2')
            ->post('/forms/chromium/convert/html', [
                'preferCssPageSize' => 'true',
                'printBackground' => 'true',
            ])
            ->body();

        return (clone $gotenberg)
            ->attach('files', $this->alsPdfA($pdf), 'rechnung.pdf')
            ->attach('facturxXml', $xml, 'factur-x.xml')
            ->post('/forms/pdfengines/factur-x', ['facturxConformanceLevel' => 'EN 16931'])
            ->body();
    }

    /**
     * Declare the PDF from Chromium as PDF/A-3b, which e-invoices need: append color profile, metadata and file id.
     * Gotenberg could convert it too, but its LibreOffice replaces the fonts.
     */
    private function alsPdfA(string $pdf): string
    {
        if (! preg_match('/trailer\s*<<\/Size (\d+)\s*\/Root (\d+) 0 R.*?>>\s*startxref\s+(\d+)\s+%%EOF\s*$/s', $pdf, $ende)
            || ! preg_match("/\\n{$ende[2]} 0 obj\\s*<<(.*?)>>\\s*endobj/s", $pdf, $katalog)) {
            throw new RuntimeException('Chromium returned a PDF with an unknown structure.');
        }
        [, $icc, $wurzel, $xref] = array_map(intval(...), $ende);
        $xmp = $icc + 1;
        $profil = file_get_contents(resource_path('vorlagen/srgb.icc'));
        $meta = "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>"
            .'<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .'<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/"><pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>'
            .'</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';

        $objekte = [
            $wurzel => "<<{$katalog[1]}/Metadata {$xmp} 0 R /OutputIntents [<</Type /OutputIntent /S /GTS_PDFA1 /OutputConditionIdentifier (sRGB) /DestOutputProfile {$icc} 0 R>>]>>",
            $icc => '<</N 3 /Length '.strlen($profil).">>\nstream\n{$profil}\nendstream",
            $xmp => '<</Type /Metadata /Subtype /XML /Length '.strlen($meta).">>\nstream\n{$meta}\nendstream",
        ];
        $tabelle = "xref\n";
        foreach ($objekte as $nr => $inhalt) {
            $tabelle .= sprintf("%d 1\n%010d 00000 n \n", $nr, strlen($pdf));
            $pdf .= "{$nr} 0 obj\n{$inhalt}\nendobj\n";
        }
        $id = md5($pdf);

        return $pdf.$tabelle.'trailer <</Size '.($xmp + 1)." /Root {$wurzel} 0 R /Prev {$xref} /ID [<{$id}><{$id}>]>>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    /**
     * Everything a template can use. The notes of invoice and contact are internal and left out on purpose.
     *
     * @return array<string, mixed>
     */
    private function werte(Ausgangsrechnung $rechnung): array
    {
        $firma = $rechnung->company;
        $kunde = $rechnung->kontakt;
        $land = fn (string $code) => $code === 'DE' ? '' : Locale::getDisplayRegion("-{$code}", 'de');
        $datum = fn (?string $iso) => $iso ? date('d.m.Y', strtotime($iso)) : '';
        $zahl = fn (float|string $wert) => number_format((float) $wert, 2, ',', '.');
        $euro = fn (float|string $wert) => $zahl($wert)."\u{a0}€";
        $kurz = fn (float|string $wert) => rtrim(rtrim($zahl($wert), '0'), ',');

        return [
            'firma' => [
                ...$firma->only(['firmenname', 'inhaber_name', 'strasse', 'plz', 'ort', 'email', 'telefon', 'website', 'steuernummer', 'ustid', 'bank_name', 'bic']),
                'land' => $land($firma->land),
                'iban' => trim(chunk_split(str_replace(' ', '', $firma->iban), 4, ' ')),
                'zahlungsbedingungen' => $firma->standard_zahlungsbedingungen,
            ],
            'kunde' => [
                ...$kunde->only(['kontaktnummer', 'firmenname', 'ansprechpartner', 'strasse', 'plz', 'ort', 'email']),
                'land' => $land($kunde->land),
            ],
            'rechnung' => [
                'nummer' => $rechnung->rechnungsnummer,
                'datum' => $datum($rechnung->rechnungsdatum),
                'leistung_von' => $datum($rechnung->leistungsdatum_von),
                'leistung_bis' => $datum($rechnung->leistungsdatum_bis),
                'faellig' => $datum($rechnung->faelligkeitsdatum),
                'netto' => $euro($rechnung->netto_betrag),
                'steuersatz' => $kurz($rechnung->steuersatz),
                'steuer' => $euro($rechnung->steuer_betrag),
                'brutto' => $euro($rechnung->brutto_betrag),
                'steuer_hinweis' => $rechnung->steuer_hinweis,
            ],
            'zeilen' => $rechnung->zeilen->sortBy('id')->values()->map(fn (Zeile $zeile, int $i) => [
                'nr' => $i + 1,
                'titel' => $zeile->titel,
                'beschreibung' => $zeile->beschreibung,
                'menge' => $kurz($zeile->menge),
                'einheit' => match ($zeile->typ) {
                    'stunden' => 'Std.',
                    'tage' => (float) $zeile->menge === 1.0 ? 'Tag' : 'Tage',
                    'anzahl' => 'Stück',
                    default => 'pauschal',
                },
                'einzelpreis' => $euro($zeile->einzelpreis),
                'gesamt' => $euro($zeile->gesamt()),
            ])->all(),
        ];
    }
}
