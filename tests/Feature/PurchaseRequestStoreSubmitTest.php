<?php

namespace Tests\Feature;

use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The create form has two buttons: "Зберегти як чернетку" (action=save_draft) and "Створити і подати" (action=submit).
 */
class PurchaseRequestStoreSubmitTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Канцтовари на січень',
            'requested_date' => now()->addDays(5)->toDateString(),
            'notes' => 'Терміново',
            'items' => [
                ['item_name' => 'Папір А4', 'item_code' => 'P-A4', 'quantity' => 10, 'unit' => 'пач', 'estimated_price' => 150, 'category' => 'канцелярські товари'],
                ['item_name' => 'Ручки', 'quantity' => 3, 'unit' => 'шт', 'estimated_price' => 12.5],
            ],
        ], $overrides);
    }

    public function test_save_draft_button_creates_a_draft(): void
    {
        $admin = $this->makeUser();

        $response = $this->actingAs($admin)->post(route('purchase-requests.store'), $this->payload(['action' => 'save_draft']));

        $response->assertRedirect(route('purchase-requests.index'));
        $response->assertSessionHas('success', 'Заявку створено');
        $purchaseRequest = PurchaseRequest::query()->sole();
        $this->assertSame('draft', $purchaseRequest->status);
        $this->assertSame($admin->id, $purchaseRequest->user_id);
        $this->assertSame(2, $purchaseRequest->items()->count());
        $this->assertSame('1537.50', $purchaseRequest->total_amount);
    }

    public function test_submit_button_creates_a_submitted_request(): void
    {
        $admin = $this->makeUser();

        $response = $this->actingAs($admin)->post(route('purchase-requests.store'), $this->payload(['action' => 'submit']));

        $response->assertRedirect(route('purchase-requests.index'));
        $response->assertSessionHas('success', 'Заявку створено і подано на розгляд');
        $purchaseRequest = PurchaseRequest::query()->sole();
        $this->assertSame('submitted', $purchaseRequest->status);
        $this->assertSame('1537.50', $purchaseRequest->total_amount);
        $this->assertSame('P-A4', PurchaseRequestItem::query()->where('item_name', 'Папір А4')->value('item_code'));
    }

    public function test_submitted_request_can_be_approved_like_one_submitted_from_the_show_page(): void
    {
        $admin = $this->makeUser();
        $this->actingAs($admin)->post(route('purchase-requests.store'), $this->payload(['action' => 'submit']));
        $purchaseRequest = PurchaseRequest::query()->sole();

        $this->actingAs($admin)->post(route('purchase-requests.approve', $purchaseRequest))
            ->assertRedirect(route('purchase-requests.show', $purchaseRequest));

        $this->assertSame('approved', $purchaseRequest->fresh()->status);
    }

    public function test_warehouse_keeper_can_create_and_submit(): void
    {
        $keeper = $this->makeUser('warehouse_keeper');

        $this->actingAs($keeper)->post(route('purchase-requests.store'), $this->payload(['action' => 'submit']))
            ->assertRedirect(route('purchase-requests.index'));

        $this->assertSame('submitted', PurchaseRequest::query()->sole()->status);
    }

    public function test_missing_action_keeps_the_old_draft_behaviour(): void
    {
        $this->actingAs($this->makeUser())->post(route('purchase-requests.store'), $this->payload())
            ->assertRedirect(route('purchase-requests.index'));

        $this->assertSame('draft', PurchaseRequest::query()->sole()->status);
    }

    public function test_unknown_action_is_rejected_and_nothing_is_saved(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->from(route('purchase-requests.create'))
            ->post(route('purchase-requests.store'), $this->payload(['action' => 'approve']));

        $response->assertRedirect(route('purchase-requests.create'));
        $response->assertSessionHasErrors(['action' => 'Невідома дія з заявкою']);
        $this->assertSame(0, PurchaseRequest::query()->count());
    }

    public function test_validation_failure_on_submit_keeps_nothing(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->from(route('purchase-requests.create'))
            ->post(route('purchase-requests.store'), $this->payload([
                'action' => 'submit',
                'requested_date' => now()->subDay()->toDateString(),
                'items' => [],
            ]));

        $response->assertRedirect(route('purchase-requests.create'));
        $response->assertSessionHasErrors([
            'requested_date' => 'Дата не може бути в минулому',
            'items' => 'Додайте хоча б один товар',
        ]);
        $this->assertSame(0, PurchaseRequest::query()->count());
        $this->assertSame(0, PurchaseRequestItem::query()->count());
    }

    public function test_invalid_item_row_on_submit_keeps_nothing(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->from(route('purchase-requests.create'))
            ->post(route('purchase-requests.store'), $this->payload([
                'action' => 'submit',
                'items' => [['item_name' => 'Папір', 'quantity' => 0, 'unit' => 'пач']],
            ]));

        $response->assertSessionHasErrors(['items.0.quantity' => 'Кількість має бути не менше 1']);
        $this->assertSame(0, PurchaseRequest::query()->count());
    }

    public function test_director_cannot_create_requests(): void
    {
        $this->actingAs($this->makeUser('director'))
            ->post(route('purchase-requests.store'), $this->payload(['action' => 'submit']))
            ->assertForbidden();

        $this->assertSame(0, PurchaseRequest::query()->count());
    }

    public function test_submit_route_still_refuses_a_request_that_is_not_a_draft(): void
    {
        $admin = $this->makeUser();
        $purchaseRequest = PurchaseRequest::factory()->for($admin)->approved()->create();

        $this->actingAs($admin)
            ->from(route('purchase-requests.show', $purchaseRequest))
            ->post(route('purchase-requests.submit', $purchaseRequest))
            ->assertRedirect(route('purchase-requests.show', $purchaseRequest))
            ->assertSessionHasErrors();

        $this->assertSame('approved', $purchaseRequest->fresh()->status);
    }

    public function test_submission_rules_allow_author_admin_and_keeper_only(): void
    {
        $author = $this->makeUser('user');
        $stranger = $this->makeUser('user');
        $purchaseRequest = PurchaseRequest::factory()->for($author)->draft()->create();

        $this->assertTrue($purchaseRequest->canBeSubmitted());
        $this->assertTrue($purchaseRequest->canBeSubmittedBy($author));
        $this->assertTrue($purchaseRequest->canBeSubmittedBy($this->makeUser('admin')));
        $this->assertTrue($purchaseRequest->canBeSubmittedBy($this->makeUser('warehouse_keeper')));
        $this->assertFalse($purchaseRequest->canBeSubmittedBy($stranger));
        $this->assertFalse($purchaseRequest->canBeSubmittedBy($this->makeUser('director')));
    }
}
