<?php

use App\Actions\Account\DeleteAccount;
use App\Models\Follow;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

it('uploads an avatar, crops to 512 square and returns the user envelope', function () {
    $user = User::factory()->create();

    $res = $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 800, 400)], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);

    $path = $user->fresh()->avatar_path;
    expect($path)->toStartWith('avatars/');
    Storage::disk('public')->assertExists($path);
    expect($res->json('data.avatar_url'))->toBe(Storage::disk('public')->url($path));

    $size = getimagesizefromstring(Storage::disk('public')->get($path));
    expect([$size[0], $size[1], $size[2]])->toBe([512, 512, IMAGETYPE_JPEG]);
});

it('rejects a non-image with the standard 422 envelope', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('avatar', 'error.details');
});

it('rejects a text file renamed to .jpg (real mime checked)', function () {
    $user = User::factory()->create();
    $file = UploadedFile::fake()->createWithContent('evil.jpg', 'not an image at all');

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => $file], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('avatar', 'error.details');
});

it('rejects files over 5 MB', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => UploadedFile::fake()->image('big.jpg')->size(5121)], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('avatar', 'error.details');
});

it('requires authentication', function () {
    $this->postJson('/api/v1/auth/me/avatar')->assertUnauthorized();
    $this->deleteJson('/api/v1/auth/me/avatar')->assertUnauthorized();
});

it('deletes the previous file on replace', function () {
    $user = User::factory()->create();
    $post = fn () => $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
        ->assertOk();

    $post();
    $old = $user->fresh()->avatar_path;
    $post();
    $new = $user->fresh()->avatar_path;

    expect($new)->not->toBe($old);
    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($new);
});

it('removes the avatar on DELETE', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/auth/me/avatar', ['avatar' => UploadedFile::fake()->image('a.webp')], ['Accept' => 'application/json'])
        ->assertOk();
    $path = $user->fresh()->avatar_path;

    $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/auth/me/avatar')
        ->assertOk()
        ->assertJsonPath('data.avatar_url', null);

    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('shows avatar_url in /auth/me and in follow rows', function () {
    $user = User::factory()->create();
    $other = User::factory()->create(['avatar_path' => 'avatars/abc.jpg']);
    $plain = User::factory()->create();
    Follow::create(['follower_id' => $user->id, 'followable_type' => User::class, 'followable_id' => $other->id]);
    Follow::create(['follower_id' => $user->id, 'followable_type' => User::class, 'followable_id' => $plain->id]);

    $this->actingAs($other, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertOk()->assertJsonPath('data.avatar_url', Storage::disk('public')->url('avatars/abc.jpg'));

    $rows = collect($this->actingAs($user, 'sanctum')->getJson('/api/v1/following')->assertOk()->json('data'));
    expect($rows->firstWhere('id', $other->id)['avatar_url'])->toBe(Storage::disk('public')->url('avatars/abc.jpg'))
        ->and($rows->firstWhere('id', $plain->id)['avatar_url'])->toBeNull();
});

it('deletes the avatar file when the account is deleted', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create(['password' => Hash::make('secret-pass-123')]);
    Storage::disk('public')->put('avatars/gone.jpg', 'x');
    $user->forceFill(['avatar_path' => 'avatars/gone.jpg'])->save();

    app(DeleteAccount::class)($user);

    Storage::disk('public')->assertMissing('avatars/gone.jpg');
    expect($user->fresh()->avatar_path)->toBeNull();
});
