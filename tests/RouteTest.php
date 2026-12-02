<?php

use Pipe\Router;

use function Pipe\route;

it("returns the shared instance from route()", function () {
    expect(route())->toBeInstanceOf(Router::class);
    expect(route())->toBe(route());
});

it("lists registered routes as method => pattern => handler", function () {
    $r = (new Router())->match("GET", "/", "home")->match(["POST", "put"], "/users/{id}", "user");

    expect($r->routes())->toBe([
        "GET" => ["/" => "home"],
        "POST" => ["/users/{id}" => "user"],
        "PUT" => ["/users/{id}" => "user"],
    ]);
});

it("overwrites a doubled match", function () {
    $r = (new Router())->match("GET", "/", "home")->match("GET", "/", "redirect");

    expect($r->routes())->toBe(["GET" => ["/" => "redirect"]]);
    expect($r->resolve("GET", "/")->handler)->toBe("redirect");
});

it("accepts a callable handler", function () {
    $r = (new Router())->match("GET", "/", fn () => "ok");
    expect($r->resolve("GET", "/")->handler)->toBeCallable();
});

it("keeps instances independent", function () {
    $r1 = (new Router())->match("GET", "/", "home");
    $r2 = (new Router())->match("GET", "/", "about");

    expect($r1->routes())->not->toBe($r2->routes());
});

it("matches with or without a trailing slash", function () {
    $r = (new Router())->match("GET", "/about", "about");

    expect($r->resolve("GET", "/about")->handler)->toBe("about");
    expect($r->resolve("GET", "/about/")->handler)->toBe("about");
    expect($r->resolve("GET", "/about//")->resolution)->toBe(Router::NOT_FOUND);
});

it("treats a trailing slash in the pattern the same way", function () {
    $r = (new Router())->match("GET", "/about/", "about");

    expect($r->resolve("GET", "/about")->handler)->toBe("about");
});

it("returns a null handler and no args when not found", function () {
    $r = (new Router())->match("GET", "/u/{id}", "u");
    $res = $r->resolve("GET", "/nope");

    expect($res->resolution)->toBe(Router::NOT_FOUND);
    expect($res->handler)->toBeNull();
    expect($res->args)->toBe([]);
    expect($res->pattern)->toBeNull();
});

it("reports the matched pattern", function () {
    $r = (new Router())->match("GET", "/users/{id}", "u");
    expect($r->resolve("GET", "/users/7")->pattern)->toBe("/users/{id}");
});
