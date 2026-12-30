<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexKontaktRequest;
use App\Http\Requests\StoreKontaktRequest;
use App\Http\Resources\KontaktResource;
use App\Models\Company;
use App\Models\Kontakt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KontaktController extends Controller
{
    /**
     * List the contacts of the user's company, optionally searched, filtered by type and sorted.
     */
    public function index(IndexKontaktRequest $request): AnonymousResourceCollection
    {
        $richtung = $request->validated('richtung', 'asc');
        $sortierung = $request->validated('sortierung', 'kontaktnummer');

        $kontakte = Kontakt::where('company_id', $request->user()->company_id)
            ->when($request->validated('typ'), fn (Builder $query, string $typ) => $query->whereIn('typ', [$typ, 'beides']))
            ->when($request->validated('suche'), fn (Builder $query, string $suche) => $query->whereAny(
                ['kontaktnummer', 'firmenname', 'ansprechpartner', 'ort', 'email'], 'like', "%{$suche}%"
            ))
            ->tap(fn (Builder $query) => match ($sortierung) {
                'name' => $query->orderByRaw('COALESCE(firmenname, ansprechpartner) '.$richtung),
                // numbers are stored as text: shorter first, so 2 comes before 10
                'kontaktnummer' => $query->orderByRaw("LENGTH(kontaktnummer) {$richtung}, kontaktnummer {$richtung}"),
                default => $query->orderBy($sortierung, $richtung),
            })
            ->orderBy('id') // tie-breaker keeps pages stable for infinite scroll
            ->paginate(25)
            ->withQueryString();

        return KontaktResource::collection($kontakte);
    }

    /**
     * Create a contact in the user's company.
     */
    public function store(StoreKontaktRequest $request): KontaktResource
    {
        $kontakt = new Kontakt($request->validated());
        $kontakt->company_id = $request->user()->company_id;
        $kontakt->save();

        // counter moves past a plain number at or above it; the where makes this safe when two saves run at once
        if (ctype_digit($kontakt->kontaktnummer)) {
            Company::whereKey($kontakt->company_id)
                ->where('naechste_kontaktnummer', '<=', (int) $kontakt->kontaktnummer)
                ->update(['naechste_kontaktnummer' => (int) $kontakt->kontaktnummer + 1]);
        }

        return new KontaktResource($kontakt);
    }

    /**
     * Save the standard text for invoice mails to this contact; empty goes back to the general text.
     */
    public function mailText(Request $request, int $id): KontaktResource
    {
        $kontakt = Kontakt::where('company_id', $request->user()->company_id)->findOrFail($id);
        $kontakt->update($request->validate(['mail_text' => ['present', 'nullable', 'string', 'max:2000']]));

        return new KontaktResource($kontakt);
    }

    /**
     * Suggest the next contact number: the company's counter, counted up while that number is taken.
     * Soft-deleted contacts count as taken, because the unique index still holds their numbers.
     */
    public function naechsteNummer(Request $request): JsonResponse
    {
        $companyId = $request->user()->company_id;
        $nummer = Company::whereKey($companyId)->value('naechste_kontaktnummer') ?? 1;

        while (Kontakt::withTrashed()->where('company_id', $companyId)->where('kontaktnummer', (string) $nummer)->exists()) {
            $nummer++;
        }

        return response()->json(['kontaktnummer' => (string) $nummer]);
    }
}
