<?php

use App\Models\Company;
use App\Models\Kontakt;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists only the contacts of the own company', function () {
    $company = Company::factory()->create();
    $own = Kontakt::factory()->for($company)->create();
    Kontakt::factory()->create();
    Kontakt::factory()->for($company)->create()->delete();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id);
});

it('lists nothing for a user without a company', function () {
    Kontakt::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('kontakte.index'))->assertOk()->assertJsonCount(0, 'data');
});

it('paginates the contacts', function () {
    $company = Company::factory()->create();
    Kontakt::factory()->count(26)->for($company)->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.index', ['page' => 2]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 26)
        ->assertJsonPath('meta.last_page', 2);
});

it('searches and filters within the own company', function () {
    $company = Company::factory()->create();
    $kunde = Kontakt::factory()->for($company)->create(['firmenname' => 'Nordlicht', 'typ' => 'kunde', 'kontaktnummer' => '1']);
    $beides = Kontakt::factory()->for($company)->create(['firmenname' => 'Nordwind', 'typ' => 'beides', 'kontaktnummer' => '2']);
    Kontakt::factory()->for($company)->create(['firmenname' => 'Nordpol', 'typ' => 'lieferant']);
    Kontakt::factory()->for($company)->create(['firmenname' => 'Südhang', 'typ' => 'kunde']);
    Kontakt::factory()->create(['firmenname' => 'Nordfremd', 'typ' => 'kunde']);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.index', ['suche' => 'nord', 'typ' => 'kunde']))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$kunde->id, $beides->id]);
});

it('sorts by the chosen column and direction', function () {
    $company = Company::factory()->create();
    $berlin = Kontakt::factory()->for($company)->create(['ort' => 'Berlin', 'kontaktnummer' => 'K-2', 'firmenname' => null, 'ansprechpartner' => 'Zora']);
    $aachen = Kontakt::factory()->for($company)->create(['ort' => 'Aachen', 'kontaktnummer' => 'K-3', 'firmenname' => 'Mitte GmbH']);
    $celle = Kontakt::factory()->for($company)->create(['ort' => 'Celle', 'kontaktnummer' => 'K-1', 'firmenname' => 'Alpha AG']);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.index'))
        ->assertJsonPath('data.*.id', [$celle->id, $berlin->id, $aachen->id]);
    $this->getJson(route('kontakte.index', ['sortierung' => 'ort', 'richtung' => 'desc']))
        ->assertJsonPath('data.*.id', [$celle->id, $berlin->id, $aachen->id]);
    $this->getJson(route('kontakte.index', ['sortierung' => 'name']))
        ->assertJsonPath('data.*.id', [$celle->id, $aachen->id, $berlin->id]);
});

it('rejects an unknown sort column', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('kontakte.index', ['sortierung' => 'password', 'richtung' => 'seitwärts']))
        ->assertJsonValidationErrors(['sortierung', 'richtung']);
});

it('rejects an unknown type', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('kontakte.index', ['typ' => 'x']))->assertJsonValidationErrors('typ');
});

it('requires authentication', function () {
    $this->getJson(route('kontakte.index'))->assertUnauthorized();
});

it('creates a contact in the own company', function () {
    $company = Company::factory()->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('kontakte.store'), [
        'typ' => 'kunde', 'kontaktnummer' => 'K-1', 'firmenname' => 'Acme',
        'strasse' => 'Weg 1', 'plz' => '12345', 'ort' => 'Berlin', 'land' => 'DE', 'company_id' => 999,
    ])->assertCreated()->assertJsonPath('data.kontaktnummer', 'K-1');

    expect(Kontakt::where('company_id', $company->id)->count())->toBe(1);
});

it('rejects a contact without name or with a duplicate number', function () {
    $company = Company::factory()->create();
    Kontakt::factory()->for($company)->create(['kontaktnummer' => 'K-1']);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('kontakte.store'), [
        'typ' => 'kunde', 'kontaktnummer' => 'K-1', 'strasse' => 'Weg 1', 'plz' => '1', 'ort' => 'B', 'land' => 'DE',
    ])->assertJsonValidationErrors(['kontaktnummer', 'firmenname', 'ansprechpartner']);
});

it('suggests the company counter, skipping taken numbers', function () {
    $company = Company::factory()->create(['naechste_kontaktnummer' => 5]);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.naechste-nummer'))->assertOk()->assertJsonPath('kontaktnummer', '5');

    Kontakt::factory()->for($company)->create(['kontaktnummer' => '5']);
    Kontakt::factory()->for($company)->create(['kontaktnummer' => '6'])->delete();
    Kontakt::factory()->create(['kontaktnummer' => '7']);

    // 5 taken, 6 deleted but still taken, 7 belongs to another company
    $this->getJson(route('kontakte.naechste-nummer'))->assertJsonPath('kontaktnummer', '7');
});

it('moves the counter past a saved number', function (string $nummer, int $zaehler) {
    $company = Company::factory()->create(['naechste_kontaktnummer' => 5]);
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->postJson(route('kontakte.store'), [
        'typ' => 'kunde', 'kontaktnummer' => $nummer, 'firmenname' => 'Acme',
        'strasse' => 'Weg 1', 'plz' => '12345', 'ort' => 'Berlin', 'land' => 'DE',
    ])->assertCreated();

    expect($company->fresh()->naechste_kontaktnummer)->toBe($zaehler);
})->with([
    'the suggested number' => ['5', 6],
    'a higher number' => ['20', 21],
    'a lower number' => ['3', 5],
    'a number with letters' => ['A-9', 5],
]);

it('sorts contact numbers by value', function () {
    $company = Company::factory()->create();
    foreach (['10', '2', '1'] as $nummer) {
        Kontakt::factory()->for($company)->create(['kontaktnummer' => $nummer]);
    }
    Sanctum::actingAs(User::factory()->create(['company_id' => $company->id]));

    $this->getJson(route('kontakte.index', ['sortierung' => 'kontaktnummer', 'richtung' => 'desc']))
        ->assertJsonPath('data.*.kontaktnummer', ['10', '2', '1']);
});

it('saves the mail text of an own contact only', function () {
    $kontakt = Kontakt::factory()->create();
    $fremd = Kontakt::factory()->create();
    Sanctum::actingAs(User::factory()->create(['company_id' => $kontakt->company_id]));

    $this->putJson(route('kontakte.mail-text', $kontakt->id), ['mail_text' => "Hallo Max,\nRechnung {nummer}"])
        ->assertOk()->assertJsonPath('data.mail_text', "Hallo Max,\nRechnung {nummer}");
    $this->putJson(route('kontakte.mail-text', $kontakt->id), ['mail_text' => str_repeat('a', 2001)])->assertJsonValidationErrors('mail_text');
    $this->putJson(route('kontakte.mail-text', $kontakt->id), ['mail_text' => ''])->assertOk()->assertJsonPath('data.mail_text', null);

    $this->putJson(route('kontakte.mail-text', $fremd->id), ['mail_text' => 'x'])->assertNotFound();
    expect($fremd->refresh()->mail_text)->toBeNull();
});
