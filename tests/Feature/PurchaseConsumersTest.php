<?php

use App\Services\PurchaseService;
use App\Services\SettlementService;
use Illuminate\Support\Str;

it('adds and removes consumers and recalculates equal shares and balances', function () {
    [$owner, $room, $members] = financeFixture();
    $payer = $members['وحید'];
    $retained = $members['محمدرضا'];
    $removed = $members['امیر'];
    $added = $members['رعنا'];
    $purchase = financeShared($room, $owner, $payer, [$retained, $removed, $members['مهدی']], 30001);
    $allocationId = $purchase->allocations->firstWhere('room_member_id', $retained->id)->id;
    $payment = app(SettlementService::class)->create($room, $owner, [
        'request_id' => (string) Str::uuid(),
        'from_member_id' => $removed->id,
        'to_member_id' => $payer->id,
        'amount_toman' => 4000,
        'paid_at' => '2026-10-12',
    ]);
    $purchaseUrl = "/api/v1/rooms/{$room->id}/purchases/{$purchase->id}";
    $version = $this->actingAs($owner)->getJson($purchaseUrl)->assertOk()->json('data.allocation_version');

    $response = $this->patchJson($purchaseUrl.'/allocations', [
        'allocation_version' => $version,
        'share_mode' => 'equal',
        'participants' => [$added->id, $retained->id],
    ]);

    $response->assertOk()
        ->assertJsonPath('data.amount_toman', 30001)
        ->assertJsonPath('data.payer_member_id', $payer->id)
        ->assertJsonCount(2, 'data.allocations')
        ->assertJsonFragment(['room_member_id' => $retained->id, 'amount_toman' => 15001, 'id' => $allocationId])
        ->assertJsonFragment(['room_member_id' => $added->id, 'amount_toman' => 15000]);

    expect($purchase->allocations()->pluck('amount_toman', 'room_member_id')->all())
        ->toEqual([$retained->id => 15001, $added->id => 15000]);
    expect(financePair($room, $retained, $payer)['amount_toman'])->toBe(15001);
    expect(financePair($room, $added, $payer)['amount_toman'])->toBe(15000);
    expect(financePair($room, $removed, $payer))->toBeNull();
    expect(financePair($room, $payer, $removed)['amount_toman'])->toBe(4000);
    $this->assertModelExists($payment);
});

it('allows a retry of the saved selection and rejects a conflicting stale edit with 409', function () {
    [$owner, $room, $members] = financeFixture();
    $purchase = financeShared($room, $owner, $members['وحید'], [$members['امیر']]);
    $url = "/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations";
    $payload = [
        'allocation_version' => $purchase->allocationVersion(),
        'share_mode' => 'equal',
        'participants' => [$members['رعنا']->id],
    ];

    $saved = $this->actingAs($owner)->patchJson($url, $payload)->assertOk()->json('data');

    $this->patchJson($url, $payload)->assertOk()->assertJsonPath('data.allocation_version', $saved['allocation_version']);
    $this->patchJson($url, array_replace($payload, ['participants' => [$members['مهدی']->id]]))->assertConflict();
    expect($purchase->allocations()->pluck('room_member_id')->all())->toBe([$members['رعنا']->id]);
});

it('updates manual shares only when they total the expense amount', function () {
    [$owner, $room, $members] = financeFixture();
    $purchase = financeShared($room, $owner, $members['وحید'], [], allocations: [
        ['room_member_id' => $members['امیر']->id, 'amount_toman' => 30000],
    ]);
    $url = "/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations";
    $payload = [
        'allocation_version' => $purchase->allocationVersion(),
        'share_mode' => 'custom',
        'allocations' => [
            ['room_member_id' => $members['محمدرضا']->id, 'amount_toman' => 19000],
            ['room_member_id' => $members['رعنا']->id, 'amount_toman' => 10000],
        ],
    ];

    $this->actingAs($owner)->patchJson($url, $payload)
        ->assertUnprocessable()
        ->assertInvalid(['allocations' => 'جمع سهم‌ها باید دقیقاً برابر مبلغ کل خرید باشد.']);
    expect($purchase->allocations()->pluck('room_member_id')->all())->toBe([$members['امیر']->id]);

    $payload['allocations'][0]['amount_toman'] = 20000;
    $this->patchJson($url, $payload)->assertOk()
        ->assertJsonPath('data.share_mode', 'custom')
        ->assertJsonCount(2, 'data.allocations');
    expect($purchase->allocations()->pluck('amount_toman', 'room_member_id')->all())
        ->toEqual([$members['محمدرضا']->id => 20000, $members['رعنا']->id => 10000]);
});

it('keeps a selected inactive consumer and rejects adding an inactive or out-of-room member with 422', function () {
    [$owner, $room, $members] = financeFixture();
    [, , $outsideMembers] = financeFixture();
    $existingConsumer = $members['امیر'];
    $purchase = financeShared($room, $owner, $members['وحید'], [$existingConsumer]);
    $existingConsumer->update(['is_active' => false]);
    $inactiveMember = $members['علی'];
    $inactiveMember->update(['is_active' => false]);
    $outsideMember = $outsideMembers['امیر'];
    $url = "/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations";
    $payload = ['allocation_version' => $purchase->allocationVersion(), 'share_mode' => 'equal'];
    $this->actingAs($owner);

    foreach ([$inactiveMember, $outsideMember] as $invalidMember) {
        $this->patchJson($url, $payload + ['participants' => [$existingConsumer->id, $invalidMember->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participants');
    }
    expect($purchase->allocations()->pluck('room_member_id')->all())->toBe([$existingConsumer->id]);

    $this->patchJson($url, $payload + ['participants' => [$existingConsumer->id, $members['رعنا']->id]])
        ->assertOk()->assertJsonCount(2, 'data.allocations');
});

it('rejects empty or repeated consumer selections with 422', function (bool $repeated, string $field) {
    [$owner, $room, $members] = financeFixture();
    $purchase = financeShared($room, $owner, $members['وحید'], [$members['امیر']]);

    $this->actingAs($owner)->patchJson("/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations", [
        'allocation_version' => $purchase->allocationVersion(),
        'share_mode' => 'equal',
        'participants' => $repeated ? [$members['رعنا']->id, $members['رعنا']->id] : [],
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($purchase->allocations()->pluck('room_member_id')->all())->toBe([$members['امیر']->id]);
})->with([
    'empty' => [false, 'participants'],
    'repeated' => [true, 'participants.0'],
]);

it('rejects editing inventory or voided purchases with 409', function () {
    [$owner, $room, $members] = financeFixture();
    $inventory = financeInventory($room, $owner, $members['وحید']);
    $shared = financeShared($room, $owner, $members['وحید'], [$members['امیر']]);
    app(PurchaseService::class)->void($room, $shared, $owner, (string) Str::uuid());
    $this->actingAs($owner);

    foreach ([$inventory, $shared] as $purchase) {
        $this->patchJson("/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations", [
            'allocation_version' => $purchase->allocationVersion(),
            'share_mode' => 'equal',
            'participants' => [$members['رعنا']->id],
        ])->assertConflict();
    }

    expect($shared->allocations()->pluck('room_member_id')->all())->toBe([$members['امیر']->id]);
    expect($inventory->allocations()->count())->toBe(0);
});

it('scopes consumer updates to the purchase room and its owner', function () {
    [$owner, $room, $members] = financeFixture();
    [$outsideOwner, $outsideRoom, $outsideMembers] = financeFixture();
    $purchase = financeShared($room, $owner, $members['وحید'], [$members['امیر']]);
    $payload = ['allocation_version' => $purchase->allocationVersion(), 'share_mode' => 'equal'];
    $url = "/api/v1/rooms/{$room->id}/purchases/{$purchase->id}/allocations";

    $this->patchJson($url, $payload + ['participants' => [$members['رعنا']->id]])->assertUnauthorized();
    $this->actingAs($outsideOwner)->patchJson($url, $payload + ['participants' => [$members['رعنا']->id]])->assertForbidden();
    $this->patchJson("/api/v1/rooms/{$outsideRoom->id}/purchases/{$purchase->id}/allocations", $payload + [
        'participants' => [$outsideMembers['رعنا']->id],
    ])->assertNotFound();

    expect($purchase->allocations()->pluck('room_member_id')->all())->toBe([$members['امیر']->id]);
});
