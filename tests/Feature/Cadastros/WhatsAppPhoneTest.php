<?php

use App\Models\Company;
use App\Models\Supplier;
use App\Models\SupplierContact;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

function whatsappPayload(array $contact): array
{
    return [
        'name' => 'Brilho Sul Higiene',
        'legal_name' => 'Brilho Sul Comércio de Higiene Ltda',
        'cnpj' => '11.222.333/0001-81',
        'contacts_sync' => 1,
        'primary_contact' => 0,
        'contacts' => [$contact],
    ];
}

it('stores the WhatsApp flag per contact, unchecked by default', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), whatsappPayload(['name' => 'Ana', 'mobile' => '(11) 91234-5678']))->assertSessionHasNoErrors();
    expect(SupplierContact::withoutGlobalScopes()->value('mobile_is_whatsapp'))->toBeFalse();

    $supplier = Supplier::query()->firstOrFail();
    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), whatsappPayload([
        'name' => 'Ana', 'phone' => '(11) 3000-0000', 'mobile' => '(11) 91234-5678', 'mobile_is_whatsapp' => '1',
    ]))->assertSessionHasNoErrors();

    expect(SupplierContact::withoutGlobalScopes()->value('mobile_is_whatsapp'))->toBeTrue();
});

it('shows the wa.me link only for a marked, valid phone', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    SupplierContact::factory()->create([
        'company_id' => $this->company->id, 'supplier_id' => $supplier->id, 'name' => 'Ana',
        'mobile' => '+55 11 91234-5678', 'mobile_is_whatsapp' => true, 'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->get(route('suppliers.show', $supplier))
        ->assertSee('https://wa.me/5511912345678', false)
        ->assertSee('rel="noopener noreferrer"', false);
});

it('shows no link and no error for a marked but invalid phone', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    SupplierContact::factory()->create([
        'company_id' => $this->company->id, 'supplier_id' => $supplier->id, 'name' => 'Ana',
        'mobile' => 'abc', 'mobile_is_whatsapp' => true, 'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->get(route('suppliers.show', $supplier))
        ->assertOk()
        ->assertDontSee('wa.me/', false);
});

it('isolates the WhatsApp contact from another company', function () {
    $other = Company::factory()->create();
    $otherSupplier = Supplier::factory()->create(['company_id' => $other->id]);

    $this->actingAs($this->admin)->get(route('suppliers.show', $otherSupplier))->assertNotFound();
});

it('saves the phone and WhatsApp flag of the company settings', function () {
    $this->actingAs($this->admin)->put(route('settings.company.update'), [
        'document_alert_days' => 30,
        'timezone' => 'America/Sao_Paulo',
        'phone' => '(11) 3000-0000',
        'phone_is_whatsapp' => '1',
    ])->assertSessionHasNoErrors();

    $company = $this->company->fresh();
    expect($company->phone)->toBe('(11) 3000-0000')->and($company->phone_is_whatsapp)->toBeTrue();
});

it('saves the phone and WhatsApp flag of a user and rejects letters in the phone', function () {
    $member = memberFor($this->company, 'admin', ['name' => 'Bia']);

    $this->actingAs($this->admin)->put(route('settings.users.update', $member), [
        'name' => 'Bia',
        'role' => roleOf($this->company, 'admin')->uuid,
        'phone' => '(11) 91234-5678',
        'phone_is_whatsapp' => '1',
    ])->assertSessionHasNoErrors();

    expect($member->fresh()->phone)->toBe('(11) 91234-5678')->and($member->fresh()->phone_is_whatsapp)->toBeTrue();

    $this->actingAs($this->admin)->put(route('settings.users.update', $member), [
        'name' => 'Bia',
        'role' => roleOf($this->company, 'admin')->uuid,
        'phone' => 'telefone',
    ])->assertSessionHasErrors('phone');
});

it('makes the primary contact phone in the supplier list open WhatsApp when marked', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Lista WA']);
    SupplierContact::factory()->create([
        'company_id' => $this->company->id, 'supplier_id' => $supplier->id, 'name' => 'Ana Lista',
        'phone' => '(11) 3000-0000', 'mobile' => '(11) 91234-5678', 'mobile_is_whatsapp' => true, 'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->get(route('suppliers.index'))
        ->assertSee('https://wa.me/5511912345678', false)
        ->assertSee('target="_blank"', false);
});

it('keeps the supplier list phone as plain text when the phone is not marked', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Lista sem WA']);
    SupplierContact::factory()->create([
        'company_id' => $this->company->id, 'supplier_id' => $supplier->id, 'name' => 'Bruno Lista',
        'phone' => '(11) 3000-0000', 'mobile' => '(11) 91234-5678', 'mobile_is_whatsapp' => false, 'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->get(route('suppliers.index'))->assertOk()->assertDontSee('wa.me/', false);
});
