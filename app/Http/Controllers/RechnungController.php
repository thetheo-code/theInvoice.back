<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexRechnungRequest;
use App\Http\Requests\StoreAusgangsrechnungRequest;
use App\Models\Ausgangsrechnung;
use App\Models\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
     * Create an outgoing invoice with its lines as a draft. The amounts are calculated here, never taken from the client.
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

            // counter moves past a number in the company's own scheme; the where makes this safe when two saves run at once
            $company = Company::findOrFail($rechnung->company_id);
            $nummer = Str::after($rechnung->rechnungsnummer, $company->rechnungsnummer_praefix);
            if ($rechnung->rechnungsnummer === $company->rechnungsnummer_praefix.$nummer && ctype_digit($nummer) && strlen($nummer) < 10) {
                Company::whereKey($company->id)
                    ->where('naechste_rechnungsnummer', '<=', (int) $nummer)
                    ->update(['naechste_rechnungsnummer' => (int) $nummer + 1]);
            }
        });

        return response()->json(['data' => ['id' => $rechnung->id]], 201);
    }

    /**
     * Defaults for a new outgoing invoice: next free number, payment term and tax status of the company.
     */
    public function vorgaben(Request $request): JsonResponse
    {
        $company = Company::find($request->user()->company_id);
        abort_if($company === null, 404);

        $nummer = $company->naechste_rechnungsnummer;
        while (Ausgangsrechnung::where('company_id', $company->id)->where('rechnungsnummer', $company->rechnungsnummer_praefix.$nummer)->exists()) {
            $nummer++;
        }

        return response()->json([
            'rechnungsnummer' => $company->rechnungsnummer_praefix.$nummer,
            'zahlungsziel_tage' => (int) $company->zahlungsziel_tage,
            'kleinunternehmer' => (bool) $company->kleinunternehmer,
        ]);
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
