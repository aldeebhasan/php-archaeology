<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Parser;

use CodeArchaeology\Model\Reference;
use CodeArchaeology\Parser\ArtifactExtractor;
use CodeArchaeology\Parser\ReferenceCollector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceCollectorTest extends TestCase
{
    /** @return iterable<string, array{string, list<array{?string, string, string}>}> */
    public static function snippets(): iterable
    {
        yield 'function call, namespaced with global fallback' => [
            'function f() { g(); \strlen(""); }',
            [['App\f', 'App\g', 'call'], ['App\f', 'g', 'call'], ['App\f', 'strlen', 'call']],
        ];
        yield 'new, X::CONST and X::class' => [
            'class A { function m() { new B(); B::LIMIT; B::class; } }',
            [['App\A::m', 'App\B', 'new'], ['App\A::m', 'App\B', 'static'], ['App\A::m', 'App\B', 'static']],
        ];
        yield 'self::' => [
            'class A { static function m() { self::n(); } }',
            [['App\A::m', 'App\A', 'static'], ['App\A::m', 'App\A::n', 'static']],
        ];
        yield 'parent::' => [
            'class A extends B { function m() { parent::m(); } }',
            [['App\A', 'App\B', 'extends'], ['App\A::m', 'App\B', 'static'], ['App\A::m', 'App\B::m', 'static']],
        ];
        yield 'nullable, union and self types' => [
            'class K { function f(?A $a, B|C|null $b, int $i): self {} }',
            [['App\K::f', 'App\K', 'type_hint'], ['App\K::f', 'App\A', 'type_hint'], ['App\K::f', 'App\B', 'type_hint'], ['App\K::f', 'App\C', 'type_hint']],
        ];
        yield 'property types and interface extends' => [
            'interface I extends J, K {} class P { private ?Q $q; }',
            [['App\I', 'App\J', 'extends'], ['App\I', 'App\K', 'extends'], ['App\P', 'App\Q', 'type_hint']],
        ];
        yield 'instance calls are name-only, including ?->' => [
            '$o->m(); $o?->n();',
            [[null, '::m', 'method'], [null, '::n', 'method']],
        ];
        yield 'dynamic forms' => [
            '$o->$m(); $f(); new $c; X::$m();',
            [[null, '*::', 'dynamic'], [null, '*()', 'dynamic'], [null, '*', 'dynamic'], [null, 'App\X', 'static'], [null, '*::', 'dynamic']],
        ];
        yield 'call_user_func' => [
            'call_user_func([$o, "run"]);',
            [[null, '*()', 'dynamic'], [null, 'run', 'string'], [null, '::run', 'callable']],
        ];
        yield 'strings that look like names' => [
            '$a = "App\\\\Foo"; $b = "\\\\App\\\\Bar::make"; $c = "not a name!";',
            [[null, 'App\Foo', 'string'], [null, 'App\Bar::make', 'string']],
        ];
        yield 'implements, trait use, instanceof and catch' => [
            'class A implements I { use T; function m($x) { try { return $x instanceof B; } catch (E $e) {} } }',
            [['App\A', 'App\I', 'implements'], ['App\A', 'App\T', 'use_trait'], ['App\A::m', 'App\B', 'instanceof'], ['App\A::m', 'App\E', 'type_hint']],
        ];
        yield 'anonymous class belongs to the enclosing method' => [
            'class A { function m() { return new class extends B { function x(): self {} }; } }',
            [['App\A::m', 'App\B', 'extends']],
        ];
        yield 'callable arrays' => [
            '[Foo::class, "bar"]; ["\\\\App\\\\Baz", "qux"]; ["name", "email"];',
            [
                [null, 'App\Foo', 'static'], [null, 'bar', 'string'], [null, 'App\Foo::bar', 'callable'],
                [null, 'App\Baz', 'string'], [null, 'qux', 'string'], [null, 'App\Baz::qux', 'callable'],
                [null, 'name', 'string'], [null, 'email', 'string'],
            ],
        ];
        yield 'variable classes' => [
            '$c::make(); $c::LIMIT; $o::class;',
            [[null, '*', 'dynamic'], [null, '::make', 'static'], [null, '*', 'dynamic']],
        ];
        yield 'property reads may call a method of that name' => [
            '$post->author; $post?->tags; $post->$field;',
            [[null, '::author', 'property'], [null, '::tags', 'property']],
        ];
        yield 'Laravel real-time facades call the real class' => [
            '\\Facades\\App\\Billing::charge();',
            [[null, 'App\Billing', 'static'], [null, 'App\Billing::charge', 'static']],
        ];
        yield 'attributes' => [
            '#[Route] function f() {}',
            [['App\f', 'App\Route', 'new']],
        ];
    }

    /** @param list<array{?string, string, string}> $expected */
    #[DataProvider('snippets')]
    public function testCollectsReferences(string $code, array $expected): void
    {
        $collector = new ReferenceCollector();
        ArtifactExtractor::extract('x.php', "<?php\nnamespace App;\n{$code}\n", $collector);

        self::assertSame(
            $expected,
            array_map(static fn (Reference $r): array => [$r->fromFqn, $r->toFqn, $r->kind], $collector->references),
        );
    }
}
