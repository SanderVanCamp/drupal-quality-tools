<?php

declare(strict_types=1);

namespace SanderVanCamp\DrupalQualityTools\PHPStan\Collectors;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * Collects class hierarchy information across all analysed files.
 *
 * @implements \PHPStan\Collectors\Collector<\PhpParser\Node\Stmt\Class_, array{name: string|null, parent: string|null, reportable: bool, line: int}>
 */
final class ClassDeclarationCollector implements Collector {

  /**
   * {@inheritdoc}
   */
  public function getNodeType(): string {
    return Class_::class;
  }

  /**
   * {@inheritdoc}
   */
  public function processNode(Node $node, Scope $scope): array {
    return [
      'name' => $node->namespacedName?->toString(),
      'parent' => self::getParentClassName($node),
      'reportable' => $node->namespacedName !== NULL
        && !$node->isFinal()
        && !$node->isAbstract()
        && !self::hasApiAnnotation($node),
      'line' => $node->getStartLine(),
    ];
  }

  /**
   * Gets the fully qualified parent class name.
   */
  private static function getParentClassName(Class_ $node): ?string {
    if ($node->extends === NULL) {
      return NULL;
    }

    $resolved_name = $node->extends->getAttribute('resolvedName');
    if ($resolved_name instanceof Name) {
      return $resolved_name->toString();
    }

    return $node->extends->toString();
  }

  /**
   * Determines whether the class is marked as an extension API.
   */
  private static function hasApiAnnotation(Class_ $node): bool {
    $doc_comment = $node->getDocComment();
    if ($doc_comment === NULL) {
      return FALSE;
    }

    return preg_match('/@api\b/', $doc_comment->getText()) === 1;
  }

}
