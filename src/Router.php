<?php

declare(strict_types=1);

namespace Pipe;

use InvalidArgumentException;

/**
 * Generic URL-pattern router. Knows nothing about the filesystem.
 *
 * Pattern syntax (see README for the full rules):
 *   /users/{id}                 one parameter = one whole segment
 *   /articles/{slug},{id}.html  several parameters + literal text in one segment
 *   /docs/{...path}             catch-all, must be the last segment
 */
class Router
{
    public const FOUND = 0;
    public const NOT_FOUND = 1;

    /** Method key for routes that answer every HTTP method. */
    public const ANY = '*';

    private const NAME = '[A-Za-z_][A-Za-z0-9_]{0,31}';

    private const STATIC = 0;
    private const PARAM = 1;
    private const CATCH_ALL = 2;

    private static ?Router $instance = null;

    /** @var array<string, array<string, array{handler: mixed, segments: list<array>, key: list<int>}>> */
    private array $routes = [];

    /** @var array<string, list<array{0: string, 1: array}>> candidates per method, sorted by specificity */
    private array $sorted = [];

    public static function getInstance(): static
    {
        return self::$instance ??= new static();
    }

    /**
     * Register a handler for one or more HTTP methods ("GET", ["GET", "POST"], or Router::ANY).
     * Registering the same method + pattern again replaces the handler.
     *
     * @throws InvalidArgumentException when the pattern is malformed
     */
    public function match(string|array $methods, string $pattern, mixed $handler): self
    {
        $compiled = self::compile($pattern);

        foreach ((array) $methods as $method) {
            $this->routes[strtoupper($method)][$pattern] = ['handler' => $handler] + $compiled;
        }
        $this->sorted = [];

        return $this;
    }

    /** Register a handler for every HTTP method. */
    public function any(string $pattern, mixed $handler): self
    {
        return $this->match(self::ANY, $pattern, $handler);
    }

    /**
     * Resolve a request. $uri is the raw request target (e.g. $_SERVER['REQUEST_URI']):
     * the query string and fragment are ignored, each path segment is percent-decoded exactly once.
     *
     * @return object{resolution: int, handler: mixed, args: array<string, string>, pattern: ?string}
     */
    public function resolve(string $method, string $uri): object
    {
        $segments = array_map('rawurldecode', self::split(self::path($uri)));

        // Nothing routes "." / ".." segments or values with a slash, backslash or control character.
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || preg_match('~[/\\\\\x00-\x1F\x7F]~', $segment)) {
                $segments = null;
                break;
            }
        }

        foreach ($segments === null ? [] : $this->candidates(strtoupper($method)) as [$pattern, $route]) {
            $args = self::matchSegments($route['segments'], $segments);
            if ($args !== null) {
                return (object) [
                    'resolution' => self::FOUND,
                    'handler' => $route['handler'],
                    'args' => $args,
                    'pattern' => $pattern,
                ];
            }
        }

        return (object) [
            'resolution' => self::NOT_FOUND,
            'handler' => null,
            'args' => [],
            'pattern' => null,
        ];
    }

    /** @return array<string, array<string, mixed>> method => pattern => handler */
    public function routes(): array
    {
        return array_map(
            fn (array $byPattern) => array_map(fn (array $route) => $route['handler'], $byPattern),
            $this->routes
        );
    }

    /**
     * Candidate routes for a method, most specific first.
     * HEAD falls back to GET routes; ANY routes apply to every method.
     */
    private function candidates(string $method): array
    {
        if (isset($this->sorted[$method])) {
            return $this->sorted[$method];
        }

        $sources = [$method];
        if ($method === 'HEAD') {
            $sources[] = 'GET';
        }
        $sources[] = self::ANY;

        $list = [];
        foreach (array_unique($sources) as $priority => $source) {
            foreach ($this->routes[$source] ?? [] as $pattern => $route) {
                $list[] = [$pattern, $route, $priority];
            }
        }

        usort($list, function (array $a, array $b): int {
            return self::compareKeys($a[1]['key'], $b[1]['key'])
                ?: ($a[2] <=> $b[2])
                ?: strcmp($a[0], $b[0]);
        });

        return $this->sorted[$method] = array_map(fn (array $c) => [$c[0], $c[1]], $list);
    }

    /** @return array{segments: list<array>, key: list<int>} */
    private static function compile(string $pattern): array
    {
        if ($pattern === '' || $pattern[0] !== '/') {
            throw new InvalidArgumentException("Route pattern must start with '/': $pattern");
        }

        $parts = self::split(self::trimSlash($pattern));
        $segments = [];
        $key = [];
        $names = [];
        $last = count($parts) - 1;

        foreach ($parts as $i => $part) {
            if ($part === '') {
                throw new InvalidArgumentException("Route pattern contains an empty segment: $pattern");
            }

            if (preg_match('~^\{\.\.\.(' . self::NAME . ')\}$~D', $part, $m)) {
                if ($i !== $last) {
                    throw new InvalidArgumentException("Catch-all must be the last segment: $pattern");
                }
                self::claim($names, $m[1], $pattern);
                $segments[] = ['type' => self::CATCH_ALL, 'name' => $m[1]];
                array_push($key, self::CATCH_ALL, 0, 0);
                continue;
            }

            if (!str_contains($part, '{') && !str_contains($part, '}')) {
                $segments[] = ['type' => self::STATIC, 'value' => $part];
                array_push($key, self::STATIC, 0, 0);
                continue;
            }

            $segments[] = self::compileSegment($part, $pattern, $names, $key);
        }

        return ['segments' => $segments, 'key' => $key];
    }

    private static function compileSegment(string $part, string $pattern, array &$names, array &$key): array
    {
        $tokens = preg_split('~(\{[^{}]*\})~', $part, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        $params = [];
        $literal = 0;
        $previousWasParam = false;

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            if ($token[0] === '{') {
                if (!preg_match('~^\{(' . self::NAME . ')\}$~D', $token, $m)) {
                    throw new InvalidArgumentException("Invalid parameter $token in route pattern: $pattern");
                }
                if ($previousWasParam) {
                    throw new InvalidArgumentException("Adjacent parameters need literal text between them: $pattern");
                }
                self::claim($names, $m[1], $pattern);
                $params[] = $m[1];
                $regex .= '(?<' . $m[1] . '>.+?)';
                $previousWasParam = true;
                continue;
            }
            if (str_contains($token, '{') || str_contains($token, '}')) {
                throw new InvalidArgumentException("Unbalanced brace in route pattern: $pattern");
            }
            $regex .= preg_quote($token, '~');
            $literal += strlen($token);
            $previousWasParam = false;
        }

        array_push($key, self::PARAM, count($params), -$literal);

        return ['type' => self::PARAM, 'regex' => '~^' . $regex . '$~sD', 'params' => $params];
    }

    private static function claim(array &$names, string $name, string $pattern): void
    {
        if (isset($names[$name])) {
            throw new InvalidArgumentException("Duplicate parameter {$name} in route pattern: $pattern");
        }
        $names[$name] = true;
    }

    /** @return array<string, string>|null */
    private static function matchSegments(array $route, array $request): ?array
    {
        $args = [];

        foreach ($route as $i => $segment) {
            if ($segment['type'] === self::CATCH_ALL) {
                $rest = array_slice($request, $i);
                if ($rest === [] || in_array('', $rest, true)) {
                    return null;
                }
                $args[$segment['name']] = implode('/', $rest);

                return $args;
            }

            if (!isset($request[$i])) {
                return null;
            }

            if ($segment['type'] === self::STATIC) {
                if ($request[$i] !== $segment['value']) {
                    return null;
                }
                continue;
            }

            if (!preg_match($segment['regex'], $request[$i], $m)) {
                return null;
            }
            foreach ($segment['params'] as $name) {
                $args[$name] = $m[$name];
            }
        }

        return count($route) === count($request) ? $args : null;
    }

    private static function compareKeys(array $a, array $b): int
    {
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }

        return count($b) <=> count($a);
    }

    /** Path part of a request target, without query string or fragment. */
    private static function path(string $uri): string
    {
        $path = substr($uri, 0, strcspn($uri, '?#'));
        $path = $path === '' ? '/' : $path;

        return self::trimSlash($path[0] === '/' ? $path : '/' . $path);
    }

    /** "/about/" -> "/about"; "/" stays "/". Only one trailing slash is removed. */
    private static function trimSlash(string $path): string
    {
        return strlen($path) > 1 && str_ends_with($path, '/') ? substr($path, 0, -1) : $path;
    }

    /** @return list<string> "/" -> [], "/a/b" -> ["a", "b"] */
    private static function split(string $path): array
    {
        $path = substr($path, 1);

        return $path === '' ? [] : explode('/', $path);
    }
}
