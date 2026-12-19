<?php

declare(strict_types=1);

namespace CodeArchaeology\Parser;

use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Model\ArtifactKind;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;

/** Collects the D10 artifacts of one file. Needs NameResolver to run first (D4). */
final class ArtifactExtractor extends NodeVisitorAbstract
{
    /** @var list<Artifact> */
    private array $artifacts = [];

    /** @var list<?string> enclosing class FQNs; null for an anonymous class */
    private array $classes = [];

    public function __construct(private readonly string $path)
    {
    }

    /**
     * @param NodeVisitor ...$visitors more visitors for the same traversal, such as ReferenceCollector
     * @return list<Artifact> in source order
     * @throws \PhpParser\Error on a syntax error
     */
    public static function extract(string $path, string $source, NodeVisitor ...$visitors): array
    {
        $extractor = new self($path);
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $traverser->addVisitor($extractor);
        foreach ($visitors as $visitor) {
            $traverser->addVisitor($visitor);
        }
        $traverser->traverse(ParserFactory::create()->parse($source) ?? []);

        return $extractor->artifacts;
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof Stmt\ClassLike) {
            $fqn = $node->name === null ? null : (string) $node->namespacedName;
            $this->classes[] = $fqn;

            if ($fqn !== null) {
                $kind = match (true) {
                    $node instanceof Stmt\Interface_ => ArtifactKind::Interface_,
                    $node instanceof Stmt\Trait_ => ArtifactKind::Trait_,
                    $node instanceof Stmt\Enum_ => ArtifactKind::Enum_,
                    default => ArtifactKind::Class_,
                };
                $this->add($kind, $fqn, $node);
            }
        } elseif ($node instanceof Stmt\ClassMethod) {
            $class = end($this->classes);
            if (is_string($class)) {
                $this->add(ArtifactKind::Method, $class . '::' . $node->name, $node, $node->isPrivate());
            }
        } elseif ($node instanceof Stmt\Function_) {
            $this->add(ArtifactKind::Function_, (string) $node->namespacedName, $node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Stmt\ClassLike) {
            array_pop($this->classes);
        }

        return null;
    }

    private function add(ArtifactKind $kind, string $fqn, Node $node, bool $private = false): void
    {
        $this->artifacts[] = new Artifact($kind, $fqn, $this->path, $node->getStartLine(), $node->getEndLine(), $private);
    }
}
