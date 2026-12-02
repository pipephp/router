<?php

use Pipe\Router;

function handler(Router $r, string $uri): mixed
{
    return $r->resolve("GET", $uri)->handler;
}

it("prefers static over dynamic regardless of registration order", function () {
    $a = (new Router())->match("GET", "/{slug}", "dyn")->match("GET", "/about", "static");
    $b = (new Router())->match("GET", "/about", "static")->match("GET", "/{slug}", "dyn");

    expect(handler($a, "/about"))->toBe("static");
    expect(handler($b, "/about"))->toBe("static");
    expect(handler($a, "/other"))->toBe("dyn");
});

it("compares segments left to right", function () {
    $r = (new Router())
        ->match("GET", "/{a}/edit", "dyn-static")
        ->match("GET", "/users/{id}", "static-dyn");

    expect(handler($r, "/users/edit"))->toBe("static-dyn");
});

it("ranks: static, one param, more literal text, more params, catch-all", function () {
    $r = (new Router())
        ->match("GET", "/{...path}", "catch-all")
        ->match("GET", "/a/{slug},{id}.html", "two-params")
        ->match("GET", "/a/{article}.html", "one-param-suffix")
        ->match("GET", "/a/{any}", "one-param")
        ->match("GET", "/a/x,y.html", "static");

    expect(handler($r, "/a/x,y.html"))->toBe("static");
    expect(handler($r, "/a/p,q.html"))->toBe("one-param-suffix");
    expect(handler($r, "/a/p,q.htm"))->toBe("one-param");
    expect(handler($r, "/a/b/c"))->toBe("catch-all");
});

it("ranks a single param with literal text above a bare single param", function () {
    $r = (new Router())->match("GET", "/p/{id}", "bare")->match("GET", "/p/page-{n}", "prefixed");

    expect(handler($r, "/p/page-2"))->toBe("prefixed");
    expect(handler($r, "/p/2"))->toBe("bare");
});

it("prefers a deeper catch-all over a shallower one", function () {
    $r = (new Router())->match("GET", "/{...all}", "root")->match("GET", "/docs/{...path}", "docs");

    expect(handler($r, "/docs/a/b"))->toBe("docs");
    expect(handler($r, "/blog/a"))->toBe("root");
});

it("breaks exact ties by pattern text, independent of registration order", function () {
    $a = (new Router())->match("GET", "/{b}", "b")->match("GET", "/{a}", "a");
    $b = (new Router())->match("GET", "/{a}", "a")->match("GET", "/{b}", "b");

    expect(handler($a, "/x"))->toBe("a");
    expect(handler($b, "/x"))->toBe("a");
});

it("re-sorts after new routes are added", function () {
    $r = (new Router())->match("GET", "/{slug}", "dyn");
    expect(handler($r, "/about"))->toBe("dyn");

    $r->match("GET", "/about", "static");
    expect(handler($r, "/about"))->toBe("static");
});

describe("encoding", function () {
    it("decodes each captured value exactly once", function () {
        $r = (new Router())->match("GET", "/users/{id}", "u");

        expect($r->resolve("GET", "/users/J%C3%B3zef")->args)->toBe(["id" => "Józef"]);
        expect($r->resolve("GET", "/users/a%252F")->args)->toBe(["id" => "a%2F"]);
        expect($r->resolve("GET", "/users/a+b")->args)->toBe(["id" => "a+b"]);
    });

    it("never lets an encoded slash change segment boundaries", function () {
        $r = (new Router())->match("GET", "/users/{id}", "u")->match("GET", "/users/{id}/edit", "edit");

        expect($r->resolve("GET", "/users/a%2Fedit")->resolution)->toBe(Router::NOT_FOUND);
        expect($r->resolve("GET", "/users/a%2Fedit")->handler)->toBeNull();
    });

    it("refuses dot segments, separators and control characters", function (string $uri) {
        $r = (new Router())->match("GET", "/{a}", "one")->match("GET", "/{a}/{b}", "two")->match("GET", "/{...rest}", "all");

        expect($r->resolve("GET", $uri)->resolution)->toBe(Router::NOT_FOUND);
    })->with([
        "/..", "/.", "/a/../b", "/%2e%2e/x", "/.%2E", "/a%2Fb", "/a%5Cb", "/a\\b", "/a%00b", "/a%0Ab", "/a%7F",
    ]);

    it("still allows dots inside segments", function () {
        $r = (new Router())->match("GET", "/{file}", "f");

        expect($r->resolve("GET", "/a..b")->args)->toBe(["file" => "a..b"]);
        expect($r->resolve("GET", "/...")->args)->toBe(["file" => "..."]);
        expect($r->resolve("GET", "/%252e%252e")->args)->toBe(["file" => "%2e%2e"]);
    });

    it("matches decoded static segments", function () {
        $r = (new Router())->match("GET", "/café", "cafe");

        expect(handler($r, "/caf%C3%A9"))->toBe("cafe");
        expect(handler($r, "/café"))->toBe("cafe");
    });

    it("leaves invalid percent sequences as literal text", function () {
        $r = (new Router())->match("GET", "/q/{v}", "q");
        expect($r->resolve("GET", "/q/%zz")->args)->toBe(["v" => "%zz"]);
    });
});

describe("malformed patterns", function () {
    it("rejects", function (string $pattern) {
        (new Router())->match("GET", $pattern, "x");
    })->throws(InvalidArgumentException::class)->with([
        "no leading slash" => "about",
        "empty" => "",
        "empty segment" => "/a//b",
        "unclosed brace" => "/a/{id",
        "stray closing brace" => "/a/id}",
        "empty name" => "/a/{}",
        "name with dash" => "/a/{first-name}",
        "name starting with digit" => "/a/{1id}",
        "name too long" => "/a/{" . str_repeat("x", 33) . "}",
        "adjacent params" => "/a/{x}{y}",
        "duplicate names" => "/{id}/{id}",
        "catch-all not last" => "/{...path}/edit",
        "catch-all with literal" => "/files-{...path}",
        "nested brace" => "/a/{{id}}",
    ]);
});
