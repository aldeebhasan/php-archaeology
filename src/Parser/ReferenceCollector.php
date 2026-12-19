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
            if (!$node->name instanceof Node\Identifier) {
                $this->add('*', 'dynamic');
            } else {
                $this->add(($class ?? '') . '::' . $node->name, 'static');
            }
        } elseif ($node instanceof Expr\ClassConstFetch || $node instanceof Expr\StaticPropertyFetch) {
            if ($node->class instanceof Name) {
                $this->add($node->class, 'static');
            }
        } elseif ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $node->name instanceof Node\Identifier ? $this->add('::' . $node->name, 'method') : $this->add('*', 'dynamic');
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

    private function addCall(Expr\FuncCall $node): void
    {
        if (!$node->name instanceof Name) {
            $this->add('*', 'dynamic');
        } elseif (in_array(strtolower($node->name->getLast()), ['call_user_func', 'call_user_func_array'], true)) {
            $this->add('*', 'dynamic');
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
            return $name->toString();
        }
        [$self, $parent] = $this->classes === [] ? [null, null] : end($this->classes);

        return strtolower($name->toString()) === 'parent' ? $parent : $self;
    }
}
