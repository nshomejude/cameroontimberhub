<?php

it('reports ok with per-check results and no secrets', function () {
    $r = $this->getJson('/health/deep')->assertOk()
        ->assertJson(['status' => 'ok'])
        ->assertJsonStructure(['status', 'checks' => ['database', 'cache', 'queue_depth', 'failed_jobs']]);

    expect($r->getContent())->not->toContain((string) config('app.key'));
});

it('returns 503 when a check fails', function () {
    config()->set('cache.default', 'nonexistent-store');

    $this->getJson('/health/deep')->assertStatus(503)->assertJson(['status' => 'degraded']);
});

it('keeps the liveness route untouched', function () {
    $this->get('/up')->assertOk();
});
