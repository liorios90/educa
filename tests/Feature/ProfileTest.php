<?php

use App\Enums\Apariencia;
use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertNull($user->fresh());
});

test('profile includes the appearance choices', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/profile')
        ->assertSee('Apariencia general')
        ->assertSee('Sistema')
        ->assertSee('Claro')
        ->assertSee('Oscuro')
        ->assertSee('data-apariencia="sistema"', false)
        ->assertSee('aria-pressed="true"', false)
        ->assertSee('css/apariencia.css', false);
});

test('the chosen dark appearance is saved and applied to the screen', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch('/profile/apariencia', [
            'apariencia' => 'oscuro',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile')
        ->assertCookie('apariencia', 'oscuro');

    expect($user->refresh()->apariencia)->toBe(Apariencia::Oscuro);

    $this->actingAs($user)
        ->get('/profile')
        ->assertSee('data-apariencia="oscuro"', false)
        ->assertSee('class="dark"', false);
});

test('light appearance keeps the screen out of dark mode', function () {
    $user = User::factory()->create([
        'apariencia' => Apariencia::Oscuro,
    ]);

    $this->actingAs($user)
        ->patch('/profile/apariencia', [
            'apariencia' => 'claro',
        ])
        ->assertRedirect('/profile');

    expect($user->refresh()->apariencia)->toBe(Apariencia::Claro);

    $this->actingAs($user)
        ->get('/profile')
        ->assertSee('data-apariencia="claro"', false)
        ->assertDontSee('class="dark"', false);
});

test('the account appearance wins over the browser cookie', function () {
    $user = User::factory()->create([
        'apariencia' => Apariencia::Claro,
    ]);

    $this->actingAs($user)
        ->withCookie('apariencia', 'oscuro')
        ->get('/profile')
        ->assertSee('data-apariencia="claro"', false)
        ->assertDontSee('class="dark"', false);
});

test('a guest with a remembered appearance sees that presentation', function () {
    $this->withCookie('apariencia', 'oscuro')
        ->get(route('login'))
        ->assertSee('data-apariencia="oscuro"', false)
        ->assertSee('class="dark"', false);
});

test('an unknown appearance is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/profile')
        ->patch('/profile/apariencia', [
            'apariencia' => 'azul',
        ])
        ->assertRedirect('/profile')
        ->assertSessionHasErrors([
            'apariencia' => 'Elige claro, oscuro o la apariencia del sistema.',
        ]);

    expect($user->refresh()->apariencia)->toBe(Apariencia::Sistema);
});

test('appearance is required', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/profile')
        ->patch('/profile/apariencia', [])
        ->assertRedirect('/profile')
        ->assertSessionHasErrors([
            'apariencia' => 'Elige una apariencia.',
        ]);

    expect($user->refresh()->apariencia)->toBe(Apariencia::Sistema);
});

test('guests cannot change the appearance', function () {
    $this->patch('/profile/apariencia', [
        'apariencia' => 'oscuro',
    ])->assertRedirect(route('login'));
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});
