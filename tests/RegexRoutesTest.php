<?php

use Pipe\Router;

function found(Router $r, string $uri, string $method = "GET"): array|false
{
    $res = $r->resolve($method, $uri);

    return $res->resolution === Router::FOUND ? [$res->handler, $res->args] : false;
}

it("routes the root", function () {
    $r = (new Router())->match("GET", "/", "home");
    expect(found($r, "/"))->toBe(["home", []]);
    expect(found($r, ""))->toBe(["home", []]);
});

it("does not route to a different static path", function () {
    $r = (new Router())->match("GET", "/k", "k");
    expect(found($r, "/"))->toBeFalse();
    expect(found($r, "/kk"))->toBeFalse();
});

it("matches static paths case-sensitively", function () {
    $r = (new Router())->match("GET", "/About", "about");
    expect(found($r, "/about"))->toBeFalse();
    expect(found($r, "/About"))->toBe(["about", []]);
});

it("returns named params", function () {
    $r = (new Router())->match("GET", "/{category}/{id}", "x");
    expect(found($r, "/books/432"))->toBe(["x", ["category" => "books", "id" => "432"]]);
});

it("never lets a parameter cross a segment boundary", function () {
    $r = (new Router())->match("GET", "/users/{id}", "user");
    expect(found($r, "/users/1/2/3"))->toBeFalse();
    expect(found($r, "/users/"))->toBeFalse();
    expect(found($r, "/users"))->toBeFalse();
});

it("matches several params and literal text in one segment", function () {
    $r = (new Router())->match("GET", "/articles/{slug},{id}.html", "art");
    expect(found($r, "/articles/hello-world,123.html"))->toBe(["art", ["slug" => "hello-world", "id" => "123"]]);
    expect(found($r, "/articles/hello-world,123.htm"))->toBeFalse();
    expect(found($r, "/articles/hello-world.html"))->toBeFalse();
});

it("gives earlier params the shortest possible value", function () {
    $r = (new Router())->match("GET", "/a/{x},{y}", "a");
    expect(found($r, "/a/1,2,3"))->toBe(["a", ["x" => "1", "y" => "2,3"]]);
});

it("matches a literal prefix", function () {
    $r = (new Router())->match("GET", "/articles/article-{id}", "pre");
    expect(found($r, "/articles/article-42"))->toBe(["pre", ["id" => "42"]]);
    expect(found($r, "/articles/article-"))->toBeFalse();
});

it("escapes literal text", function () {
    $r = (new Router())
        ->match("GET", "/feed.xml", "feed")
        ->match("GET", "/a~b(c)[d]+*", "weird");
    expect(found($r, "/feed.xml"))->toBe(["feed", []]);
    expect(found($r, "/feedXxml"))->toBeFalse();
    expect(found($r, "/a~b(c)[d]+*"))->toBe(["weird", []]);
});

it("matches the legacy url example", function () {
    $r = (new Router())->match("GET", "/folder/inside/a/folder/{article}.html", "legacy");
    expect(found($r, "/folder/inside/a/folder/article-title,234234234,53453,255,sort,443.html?dir=2"))
        ->toBe(["legacy", ["article" => "article-title,234234234,53453,255,sort,443"]]);
});

it("lets a param contain dots when followed by a literal suffix", function () {
    $r = (new Router())->match("GET", "/f/{name}.json", "f");
    expect(found($r, "/f/v1.2.json"))->toBe(["f", ["name" => "v1.2"]]);
});

it("ignores the query string and fragment", function () {
    $r = (new Router())->match("GET", "/search", "s");
    expect(found($r, "/search?q=a/b#top"))->toBe(["s", []]);
    expect(found($r, "/search#x"))->toBe(["s", []]);
});

it("matches catch-all routes", function () {
    $r = (new Router())->match("GET", "/docs/{...path}", "docs");
    expect(found($r, "/docs/a"))->toBe(["docs", ["path" => "a"]]);
    expect(found($r, "/docs/a/b/c"))->toBe(["docs", ["path" => "a/b/c"]]);
    expect(found($r, "/docs/a/b/"))->toBe(["docs", ["path" => "a/b"]]);
    expect(found($r, "/docs"))->toBeFalse();
    expect(found($r, "/docs/a//b"))->toBeFalse();
});

it("matches a root catch-all", function () {
    $r = (new Router())->match("GET", "/{...path}", "all");
    expect(found($r, "/anything/inside/another"))->toBe(["all", ["path" => "anything/inside/another"]]);
    expect(found($r, "/"))->toBeFalse();
});

describe("methods", function () {
    it("does not route to an unregistered method", function () {
        $r = (new Router())->match("GET", "/", "home");
        expect(found($r, "/", "POST"))->toBeFalse();
    });

    it("is case-insensitive about methods", function () {
        $r = (new Router())->match("get", "/", "home");
        expect(found($r, "/", "get"))->toBe(["home", []]);
        expect(found($r, "/", "GET"))->toBe(["home", []]);
    });

    it("serves HEAD from GET routes unless HEAD is registered", function () {
        $r = (new Router())->match("GET", "/", "get")->match("GET", "/h", "get-h")->match("HEAD", "/h", "head-h");
        expect(found($r, "/", "HEAD"))->toBe(["get", []]);
        expect(found($r, "/h", "HEAD"))->toBe(["head-h", []]);
    });

    it("answers every method with any()", function () {
        $r = (new Router())->any("/page", "page");
        foreach (["GET", "POST", "PUT", "PATCH", "DELETE", "HEAD", "OPTIONS"] as $m) {
            expect(found($r, "/page", $m))->toBe(["page", []]);
        }
    });

    it("prefers a method-specific route over any() at equal specificity", function () {
        $r = (new Router())->any("/page", "any")->match("POST", "/page", "post");
        expect(found($r, "/page", "POST"))->toBe(["post", []]);
        expect(found($r, "/page", "GET"))->toBe(["any", []]);
    });
});
