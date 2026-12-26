<?php

uses()->group('spa');

test('web routes serve the SPA shell', function (string $path) {
    $this->withoutVite();

    $this->get($path)
        ->assertOk()
        ->assertSee('<div id="app"></div>', escape: false);
})->with(['/', '/login', '/register', '/makers/some-maker']);

test('unknown api routes are not swallowed by the SPA', function () {
    $this->getJson('/api/v1/does-not-exist')->assertNotFound();
});

test('the API docs viewer is not swallowed by the SPA and stays closed outside local', function () {
    // Scramble's viewer is for the local environment only; tests run as "testing"
    $this->get('/docs/api')->assertForbidden();
});
