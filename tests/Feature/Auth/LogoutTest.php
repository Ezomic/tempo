<?php

declare(strict_types=1);

use App\Models\User;

it('tells the browser to drop its caches on logout', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect('/')
        ->assertHeader('Clear-Site-Data', '"cache"');

    $this->assertGuest();
});
