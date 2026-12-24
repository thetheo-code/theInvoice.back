<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexKontaktRequest;
use App\Http\Requests\StoreKontaktRequest;
use App\Http\Resources\KontaktResource;
use App\Models\Kontakt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KontaktController extends Controller
{
    /**
     * List the contacts of the user's company, optionally searched, filtered by type and sorted.
     */
    public function index(IndexKontaktRequest $request): AnonymousResourceCollection
    {
        $richtung = $request->validated('richtung', 'asc');

        $kontakte = Kontakt::where('company_id', $request->user()->company_id)
            ->when($request->validated('typ'), fn (Builder $query, string $typ) => $query->whereIn('typ', [$typ, 'beides']))
            ->when($request->validated('suche'), fn (Builder $query, string $suche) => $query->whereAny(
                ['kontaktnummer', 'firmenname', 'ansprechpartner', 'ort', 'email'], 'like', "%{$suche}%"
            ))
            ->when(
                $request->validated('sortierung', 'kontaktnummer') === 'name',
                fn (Builder $query) => $query->orderByRaw('COALESCE(firmenname, ansprechpartner) '.$richtung),
                fn (Builder $query) => $query->orderBy($request->validated('sortierung', 'kontaktnummer'), $richtung),
            )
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

        return new KontaktResource($kontakt);
    }
}
