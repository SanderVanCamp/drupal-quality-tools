<?php

declare(strict_types=1);

namespace SanderVanCamp\DrupalQualityTools\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Requires static methods where that cannot break inheritance contracts.
 *
 * @implements \PHPStan\Rules\Rule<\PhpParser\Node\Stmt\ClassMethod>
 */
final class MethodWithoutThisShouldBeStaticRule implements Rule {

  /**
   * {@inheritdoc}
   */
  public function getNodeType(): string {
    return ClassMethod::class;
  }

  /**
   * {@inheritdoc}
   */
  public function processNode(Node $node, Scope $scope): array {
    if ($node->isStatic() || $node->isMagic() || $node->isAbstract()) {
      return [];
    }

    $class = $scope->getClassReflection();
    if (
      $class === NULL
      || $class->isAnonymous()
      || $class->isInterface()
      || $class->isTrait()
    ) {
      return [];
    }

    if (!self::canSafelyBeStatic($node, $class)) {
      return [];
    }

    if (self::usesThis($node)) {
      return [];
    }

    $message = sprintf(
      'Method %s::%s() does not use $this and should be static.',
      $class->getDisplayName(),
      $node->name->toString()
    );

    return [
      RuleErrorBuilder::message($message)
        ->identifier('drupalQualityTools.methodShouldBeStatic')
        ->build(),
    ];
  }

  /**
   * Determines whether changing the method to static is contract-safe.
   */
  private static function canSafelyBeStatic(
    ClassMethod $method,
    ClassReflection $class,
  ): bool {
    $method_name = $method->name->toString();

    if (self::traitDeclaresMethod($class, $method_name)) {
      return FALSE;
    }

    if ($method->isPrivate()) {
      return TRUE;
    }

    if (!$class->isFinal()) {
      return FALSE;
    }

    try {
      $class->getNativeReflection()
        ->getMethod($method_name)
        ->getPrototype()
        ->getName();

      return FALSE;
    }
    catch (\ReflectionException) {
      return TRUE;
    }
  }

  /**
   * Determines whether a used trait declares the method.
   */
  private static function traitDeclaresMethod(
    ClassReflection $class,
    string $method_name,
  ): bool {
    foreach ($class->getTraits(TRUE) as $trait) {
      if ($trait->hasMethod($method_name)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Determines whether a method body references $this.
   */
  private static function usesThis(ClassMethod $method): bool {
    $finder = new NodeFinder();
    $this_reference = $finder->findFirst(
      $method->getStmts() ?? [],
      static fn (Node $node): bool => $node instanceof Variable
        && $node->name === 'this'
    );

    return $this_reference !== NULL;
  }

}
