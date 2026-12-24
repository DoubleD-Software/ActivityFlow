<?php

use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Livewire\Volt\Volt;

it('lets a voter submit priorities on a fresh installation', function () {
    $this->seed(DemoSeeder::class);
    $voter = Voter::whereNull('voted_at')->first();

    $this->get('/?code='.$voter->code)->assertRedirect(route('flow.selection'));
    $this->get(route('flow.selection'))->assertOk()->assertSee('Climbing Park');

    // Film, Museum and Sports have no extra questions
    Volt::test('selection')
        ->set('priorities', [4, 5, 6])
        ->call('save')
        ->assertRedirect(route('flow.terms'));
    Volt::test('terms')
        ->set('accepted_terms', true)
        ->call('save')
        ->assertRedirect(route('view'));

    expect($voter->fresh()->voted_at)->not->toBeNull()
        ->and($voter->priorities()->pluck('activity_id')->all())->toBe([4, 5, 6]);
});
