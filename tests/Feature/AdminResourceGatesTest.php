<?php

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PaymentSettings\PaymentSettingResource;
use App\Filament\Resources\TimberLots\TimberLotResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('denies sensitive admin resources to a user with no staff permission', function (string $resource) {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect($resource::canViewAny())->toBeFalse();
    $this->get($resource::getUrl('index'))->assertStatus(403);
})->with([
    'timber lots' => TimberLotResource::class,
    'users' => UserResource::class,
    'invoices' => InvoiceResource::class,
    'orders' => OrderResource::class,
    'payment settings' => PaymentSettingResource::class,
]);
