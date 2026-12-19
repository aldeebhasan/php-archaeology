<?php

declare(strict_types=1);

namespace CodeArchaeology\Parser;

use CodeArchaeology\Model\Reference;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

/** Collects the D11 references of one file. Runs in ArtifactExtractor's traversal, after NameResolver. */
final class ReferenceCollector extends NodeVisitorAbstract
{
    /** @var list<Reference> */
    public array $references = [];

    /** @var list<?string> innermost enclosing artifact FQN, matching ArtifactExtractor's artifacts */
    private array $from = [];

    /** @var list<array{?string, ?string}> enclosing class FQN and its parent; nulls for an anonymous class */
    private array $classes = [];

    public function beforeTraverse(array $nodes): null
    {
        $this->references = $this->from = $this->classes = [];

        return null;
    }

    public function enterNode(Node $node): null
    {
        $this->enterScope($node);

        if ($node instanceof Stmt\Class_) {
            $this->add($node->extends, 'extends');
            $this->addAll($node->implements, 'implements');
        } elseif ($node instanceof Stmt\Interface_) {
            $this->addAll($node->extends, 'extends');
        } elseif ($node instanceof Stmt\Enum_) {
            $this->addAll($node->implements, 'implements');
        } elseif ($node instanceof Stmt\TraitUse) {
            $this->addAll($node->traits, 'use_trait');
        } elseif ($node instanceof Node\FunctionLike) {
            $this->addType($node->getReturnType());
        } elseif ($node instanceof Node\Param || $node instanceof Stmt\Property) {
            $this->addType($node->type);
        } elseif ($node instanceof Stmt\Catch_) {
            $this->addAll($node->types, 'type_hint');
        } elseif ($node instanceof Node\Attribute) {
            $this->add($node->name, 'new');
        } elseif ($node instanceof Expr\New_) {
            if ($node->class instanceof Name) {
                $this->add($node->class, 'new');
            } elseif ($node->class instanceof Expr) {
                $this->add('*', 'dynamic');
            } // an anonymous class: its extends/implements are collected on the class itself
        } elseif ($node instanceof Expr\StaticCall) {
            $class = $node->class instanceof Name ? $this->resolve($node->class) : null;
            $this->add($class, 'static');
            if (!$node->class instanceof Name) {
                $this->add('*', 'dynamic'); // $class::m(): any class
            }
            if (!$node->name instanceof Node\Identifier) {
                $this->add('*::', 'dynamic');
            } else {
                $this->add(($class ?? '') . '::' . $node->name, 'static');
            }
        } elseif ($node instanceof Expr\ClassConstFetch || $node instanceof Expr\StaticPropertyFetch) {
            if ($node->class instanceof Name) {
                $this->add($node->class, 'static');
            } elseif (!($node instanceof Expr\ClassConstFetch && $node->name instanceof Node\Identifier && $node->name->toLowerString() === 'class')) {
                $this->add('*', 'dynamic'); // $class::CONST; `$object::class` only reads a name
            }
        } elseif ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $node->name instanceof Node\Identifier ? $this->add('::' . $node->name, 'method') : $this->add('*::', 'dynamic');

        } elseif (($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch) && $node->name instanceof Node\Identifier) {
            $this->add('::' . $node->name, 'property'); // D27: `$post->author` may call the method author() (Eloquent relations, __get)
        } elseif ($node instanceof Expr\FuncCall) {
            $this->addCall($node);
        } elseif ($node instanceof Expr\Instanceof_ && $node->class instanceof Name) {
            $this->add($node->class, 'instanceof');
        } elseif ($node instanceof Node\Scalar\String_ && preg_match('/^\\\\?[A-Za-z_][\w\\\\]*(::\w+)?$/', $node->value) === 1) {
            $this->add(ltrim($node->value, '\\'), 'string');
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Expr\Array_) {
            $this->addCallable($node); // on leave: NameResolver has resolved `X::class` inside it by now
        }
        if ($node instanceof Stmt\ClassLike) {
            array_pop($this->classes);
        }
        if ($node instanceof Stmt\ClassLike || $node instanceof Stmt\ClassMethod || $node instanceof Stmt\Function_) {
            array_pop($this->from);
        }

        return null;
    }

    /** Mirrors ArtifactExtractor: named class-likes, their methods and functions are artifacts; anything else inherits. */
    private function enterScope(Node $node): void
    {
        $current = $this->from === [] ? null : end($this->from);

        if ($node instanceof Stmt\ClassLike) {
            $fqn = $node->name === null ? null : (string) $node->namespacedName;
            $parent = $node instanceof Stmt\Class_ && $node->extends !== null ? $node->extends->toString() : null;
            $this->classes[] = [$fqn, $parent];
            $this->from[] = $fqn ?? $current;
        } elseif ($node instanceof Stmt\ClassMethod) {
            $class = $this->classes === [] ? null : end($this->classes)[0];
            $this->from[] = $class === null ? $current : $class . '::' . $node->name;
        } elseif ($node instanceof Stmt\Function_) {
            $this->from[] = (string) $node->namespacedName;
        }
    }

    /** D27: `[X::class, 'm']` and `[$object, 'm']` are callables, so they use the method, not just name it. */
    private function addCallable(Expr\Array_ $node): void
    {
        [$target, $method] = count($node->items) === 2 ? $node->items : [null, null];
        if ($target === null || $method === null || $target->key !== null || $method->key !== null
            || !$method->value instanceof Node\Scalar\String_ || preg_match('/^[A-Za-z_]\w*$/', $method->value->value) !== 1) {
            return;
        }
        $class = match (true) {
            $target->value instanceof Expr\ClassConstFetch && $target->value->class instanceof Name
                && $target->value->name instanceof Node\Identifier && $target->value->name->toLowerString() === 'class' => $this->resolve($target->value->class),
            $target->value instanceof Node\Scalar\String_ && str_contains($target->value->value, '\\') => ltrim($target->value->value, '\\'),
            $target->value instanceof Node\Scalar => false, // ['name', 'email'] is data, not a callable
            default => '', // an object: name-only, like $object->m()
        };
        if ($class !== false) {
            $this->add(($class ?? '') . '::' . $method->value->value, 'callable');
        }
    }

    private function addCall(Expr\FuncCall $node): void
    {
        if (!$node->name instanceof Name) {
            $this->add('*()', 'dynamic'); // $f(): a function or a method, never a new class
        } elseif (in_array(strtolower($node->name->getLast()), ['call_user_func', 'call_user_func_array'], true)) {
            $this->add('*()', 'dynamic');
        } elseif ($node->name instanceof Name\FullyQualified) {
            $this->add($node->name, 'call');
        } else {
            // unqualified in a namespace: PHP tries the namespaced function, then the global one
            $namespaced = $node->name->getAttribute('namespacedName');
            if ($namespaced instanceof Name) {
                $this->add($namespaced, 'call');
            }
            $this->add($node->name, 'call');
        }
    }

    private function addType(?Node $type): void
    {
        if ($type instanceof Node\NullableType) {
            $this->addType($type->type);
        } elseif ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
            foreach ($type->types as $t) {
                $this->addType($t);
            }
        } elseif ($type instanceof Name) {
            $this->add($type, 'type_hint');
        }
    }

    /** @param array<Name> $names */
    private function addAll(array $names, string $kind): void
    {
        foreach ($names as $name) {
            $this->add($name, $kind);
        }
    }

    private function add(Name|string|null $to, string $kind): void
    {
        $to = $to instanceof Name ? $this->resolve($to) : $to;
        if ($to !== null) {
            $this->references[] = new Reference($this->from === [] ? null : end($this->from), $to, $kind);
        }
    }

    /** self/static → the enclosing class, parent → its parent; null when there is none (anonymous class, no extends). */
    private function resolve(Name $name): ?string
    {
        if (!$name->isSpecialClassName()) {
            // Laravel real-time facades: `Facades\App\Foo` proxies every call to `App\Foo`
            return preg_replace('/^Facades\\\\/i', '', $name->toString());
        }
        [$self, $parent] = $this->classes === [] ? [null, null] : end($this->classes);

        return strtolower($name->toString()) === 'parent' ? $parent : $self;
    }
}
