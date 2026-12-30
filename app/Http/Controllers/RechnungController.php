<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexRechnungRequest;
use App\Http\Requests\StoreAusgangsrechnungRequest;
use App\Http\Resources\KontaktResource;
use App\Models\Ausgangsrechnung;
use App\Models\Company;
use App\Models\Kontakt;
use App\Models\Zeile;
use App\Services\RechnungPdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class RechnungController extends Controller
{
    /**
     * List the outgoing invoices of the user's company, newest first.
     */
    public function ausgang(IndexRechnungRequest $request): JsonResponse
    {
        return $this->liste($request, 'ausgangsrechnungen', 'r.rechnungsnummer', 'r.rechnungsdatum', 'r.brutto_betrag', 'r.status');
    }

    /**
     * List the incoming invoices of the user's company, newest first. They carry no number, and count as paid once they have a payment date.
     */
    public function eingang(IndexRechnungRequest $request): JsonResponse
    {
        return $this->liste($request, 'eingangsrechnungen', 'NULL', 'r.eingangsdatum', 'r.betrag', "CASE WHEN r.zahldatum IS NULL THEN 'offen' ELSE 'bezahlt' END");
    }

    /**
     * Create an outgoing invoice with its lines, as a draft unless it is issued right away. The amounts are calculated here, never taken from the client.
     */
    public function store(StoreAusgangsrechnungRequest $request): JsonResponse
    {
        ['netto' => $netto, 'steuer' => $steuer] = $request->betraege();

        $rechnung = new Ausgangsrechnung($request->safe()->except('zeilen'));
        $rechnung->company_id = $request->user()->company_id;
        $rechnung->netto_betrag = $netto / 100;
        $rechnung->steuer_betrag = $steuer / 100;
        $rechnung->brutto_betrag = ($netto + $steuer) / 100;

        DB::transaction(function () use ($request, $rechnung): void {
            $rechnung->save();
            $rechnung->zeilen()->createMany($request->validated('zeilen'));

            // a supplier who receives an invoice is a customer too
            Kontakt::whereKey($rechnung->kontakt_id)->where('typ', 'lieferant')->update(['typ' => 'beides']);
        });

        return response()->json(['data' => ['id' => $rechnung->id]], 201);
    }

    /**
     * Defaults for a new outgoing invoice: next number of the given year (RE2026-001, restarts every year), payment term and tax status of the company.
     */
    public function vorgaben(Request $request): JsonResponse
    {
        $request->validate(['jahr' => ['nullable', 'integer', 'digits:4']]);
        $company = Company::find($request->user()->company_id);
        abort_if($company === null, 404);

        $praefix = 'RE'.($request->input('jahr') ?? now()->year).'-';
        $letzte = Ausgangsrechnung::where('company_id', $company->id)
            ->where('rechnungsnummer', 'like', $praefix.'%')
            ->orderByRaw('LENGTH(rechnungsnummer) DESC, rechnungsnummer DESC') // text column: 1000 comes after 999
            ->value('rechnungsnummer');

        return response()->json([
            'rechnungsnummer' => $praefix.sprintf('%03d', (int) substr((string) $letzte, strlen($praefix)) + 1),
            'zahlungsziel_tage' => (int) $company->zahlungsziel_tage,
            'kleinunternehmer' => (bool) $company->kleinunternehmer,
        ]);
    }

    /**
     * One invoice with contact and lines, for the overview page and the mail to the customer.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $rechnung = $this->rechnung($request, $id);

        return response()->json(['data' => [
            ...$rechnung->only(['id', 'rechnungsnummer', 'status', 'rechnungsdatum', 'leistungsdatum_von', 'leistungsdatum_bis', 'faelligkeitsdatum', 'steuer_hinweis', 'notizen']),
            'netto_betrag' => (float) $rechnung->netto_betrag,
            'steuersatz' => (float) $rechnung->steuersatz,
            'steuer_betrag' => (float) $rechnung->steuer_betrag,
            'brutto_betrag' => (float) $rechnung->brutto_betrag,
            'inhaber_name' => $rechnung->company->inhaber_name,
            'firmenname' => $rechnung->company->firmenname,
            'kontakt' => new KontaktResource($rechnung->kontakt),
            'zeilen' => $rechnung->zeilen->sortBy('id')->values()->map(fn (Zeile $zeile) => [
                ...$zeile->only(['id', 'titel', 'beschreibung', 'typ']),
                'menge' => (float) $zeile->menge,
                'einzelpreis' => (float) $zeile->einzelpreis,
                'gesamt' => $zeile->gesamt(),
            ]),
        ]]);
    }

    /**
     * Drafts have no PDF yet, because it is final once created.
     */
    public function pdf(Request $request, int $id, RechnungPdf $pdf): Response
    {
        $rechnung = $this->rechnung($request, $id);
        abort_if($rechnung->status === 'entwurf', 404);
        abort_if($rechnung->pdf_pfad === null && ! $rechnung->company->hatSteuerkennung(), 409, 'Für die E-Rechnung fehlt die Steuernummer oder USt-IdNr. deiner Firma.');

        return response($this->pdfInhalt($pdf, $rechnung), 200, ['Content-Type' => 'application/pdf']);
    }

    /**
     * An invoice of the user's company.
     */
    private function rechnung(Request $request, int $id): Ausgangsrechnung
    {
        return Ausgangsrechnung::where('company_id', $request->user()->company_id)
            ->findOrFail($id);
    }

    private function pdfInhalt(RechnungPdf $pdf, Ausgangsrechnung $rechnung): string
    {
        try {
            return $pdf->holen($rechnung);
        } catch (HttpClientException $e) {
            report($e);
            abort(503, 'Das PDF konnte nicht erstellt werden.');
        }
    }

    private function liste(IndexRechnungRequest $request, string $tabelle, string $nummer, string $datum, string $betrag, string $status): JsonResponse
    {
        $rechnungen = DB::table("{$tabelle} as r")
            ->join('kontakte as k', 'k.id', '=', 'r.kontakt_id') // soft-deleted contacts still name their old invoices
            ->where('r.company_id', $request->user()->company_id)
            ->when($request->validated('suche'), fn (Builder $query, string $suche) => $query->whereAny(
                [DB::raw('COALESCE(k.firmenname, k.ansprechpartner)'), DB::raw($nummer)], 'like', "%{$suche}%"
            ))
            // compare with null, not truthiness: 0 is a valid amount
            ->when($request->validated('datum_von') !== null, fn (Builder $query) => $query->where($datum, '>=', $request->validated('datum_von')))
            ->when($request->validated('datum_bis') !== null, fn (Builder $query) => $query->where($datum, '<=', $request->validated('datum_bis')))
            ->when($request->validated('betrag_von') !== null, fn (Builder $query) => $query->where($betrag, '>=', $request->validated('betrag_von')))
            ->when($request->validated('betrag_bis') !== null, fn (Builder $query) => $query->where($betrag, '<=', $request->validated('betrag_bis')))
            ->selectRaw("r.id, {$nummer} as rechnungsnummer, COALESCE(k.firmenname, k.ansprechpartner) as kontakt, {$datum} as datum, CAST({$betrag} AS REAL) as betrag, {$status} as status")
            ->orderByDesc('datum')
            ->orderByDesc('r.id') // tie-breaker keeps pages stable for infinite scroll
            ->paginate(25);

        return response()->json([
            'data' => $rechnungen->items(),
            'meta' => [
                'current_page' => $rechnungen->currentPage(),
                'last_page' => $rechnungen->lastPage(),
                'total' => $rechnungen->total(),
            ],
        ]);
    }
}
