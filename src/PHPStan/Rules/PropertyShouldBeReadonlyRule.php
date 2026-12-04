<?php

declare(strict_types=1);

namespace SanderVanCamp\DrupalQualityTools\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Requires readonly properties when only the constructor initializes them.
 *
 * @implements \PHPStan\Rules\Rule<\PhpParser\Node\Stmt\Class_>
 */
final class PropertyShouldBeReadonlyRule implements Rule {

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
    if ($node->namespacedName === NULL) {
      return [];
    }

    $constructor = $node->getMethod('__construct');
    if ($constructor === NULL || self::hasNestedScope($constructor)) {
      return [];
    }

    $errors = [];
    $methods = $node->getMethods();
    $class_name = $node->namespacedName->toString();

    foreach ($node->getProperties() as $property) {
      if (
        $property->type === NULL
        || $property->isStatic()
        || $property->isReadonly()
        || $property->hooks !== []
        || !self::isSafeVisibility(
          $property->isPrivate(),
          $property->isProtected(),
          $node->isFinal()
        )
      ) {
        continue;
      }

      foreach ($property->props as $property_item) {
        if ($property_item->default !== NULL) {
          continue;
        }

        $property_name = $property_item->name->toString();
        if (self::countWrites($constructor, $property_name) !== 1) {
          continue;
        }

        if (!self::hasPlainAssignment($constructor, $property_name)) {
          continue;
        }

        if (self::hasOtherMethodWrites($methods, $constructor, $property_name)) {
          continue;
        }

        $errors[] = self::createError($class_name, $property_name, $property);
      }
    }

    foreach ($constructor->params as $parameter) {
      if (!self::isReadonlyCandidateParameter($parameter, $node->isFinal())) {
        continue;
      }

      $property_name = self::getParameterName($parameter);
      if (
        $property_name === NULL
        || self::countWrites($constructor, $property_name) !== 0
        || self::hasOtherMethodWrites($methods, $constructor, $property_name)
      ) {
        continue;
      }

      $errors[] = self::createError($class_name, $property_name, $parameter);
    }

    return $errors;
  }

  /**
   * Creates a readonly-property rule error.
   */
  private static function createError(
    string $class_name,
    string $property_name,
    Node $node,
  ): IdentifierRuleError {
    return RuleErrorBuilder::message(sprintf(
      'Property %s::$%s is only initialized in the constructor and should be readonly.',
      $class_name,
      $property_name
    ))
      ->line($node->getStartLine())
      ->identifier('drupalQualityTools.propertyShouldBeReadonly')
      ->build();
  }

  /**
   * Determines whether property visibility makes readonly conversion safe.
   */
  private static function isSafeVisibility(
    bool $is_private,
    bool $is_protected,
    bool $class_is_final,
  ): bool {
    if ($is_private) {
      return TRUE;
    }

    return $class_is_final && $is_protected;
  }

  /**
   * Determines whether a parameter is a readonly candidate.
   */
  private static function isReadonlyCandidateParameter(
    Param $parameter,
    bool $class_is_final,
  ): bool {
    return $parameter->isPromoted()
      && $parameter->type !== NULL
      && !$parameter->isReadonly()
      && self::isSafeVisibility(
        $parameter->isPrivate(),
        $parameter->isProtected(),
        $class_is_final
      );
  }

  /**
   * Gets a promoted property's name.
   */
  private static function getParameterName(Param $parameter): ?string {
    if (
      !$parameter->var instanceof Variable
      || !is_string($parameter->var->name)
    ) {
      return NULL;
    }

    return $parameter->var->name;
  }

  /**
   * Determines whether a constructor contains closures or anonymous classes.
   */
  private static function hasNestedScope(ClassMethod $method): bool {
    $finder = new NodeFinder();

    return $finder->findFirst(
      $method->getStmts() ?? [],
      static fn (Node $node): bool => $node instanceof Closure
        || $node instanceof ArrowFunction
        || $node instanceof Class_
    ) !== NULL;
  }

  /**
   * Determines whether another method writes to a property.
   *
   * @param list<ClassMethod> $methods
   *   Methods declared by the class.
   * @param ClassMethod $constructor
   *   The class constructor.
   * @param string $property_name
   *   The property name to inspect.
   */
  private static function hasOtherMethodWrites(
    array $methods,
    ClassMethod $constructor,
    string $property_name,
  ): bool {
    foreach ($methods as $method) {
      if ($method === $constructor) {
        continue;
      }

      if (self::countWrites($method, $property_name) > 0) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Counts writes to a property in a method body.
   */
  private static function countWrites(
    ClassMethod $method,
    string $property_name,
  ): int {
    $finder = new NodeFinder();
    $writes = $finder->find(
      $method->getStmts() ?? [],
      static fn (Node $node): bool => self::isWriteNode($node)
    );

    $count = 0;
    foreach ($writes as $write) {
      foreach (self::getWriteTargets($write) as $target) {
        if (!self::matchesProperty($target, $property_name)) {
          continue;
        }

        $count++;
      }
    }

    return $count;
  }

  /**
   * Determines whether a plain assignment exists in a method body.
   */
  private static function hasPlainAssignment(
    ClassMethod $method,
    string $property_name,
  ): bool {
    $finder = new NodeFinder();
    $assignments = $finder->findInstanceOf(
      $method->getStmts() ?? [],
      Assign::class
    );

    foreach ($assignments as $assignment) {
      if (self::matchesProperty($assignment->var, $property_name)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Determines whether an AST node writes a variable.
   */
  private static function isWriteNode(Node $node): bool {
    return $node instanceof Assign
      || $node instanceof AssignRef
      || $node instanceof AssignOp
      || $node instanceof PreInc
      || $node instanceof PostInc
      || $node instanceof PreDec
      || $node instanceof PostDec
      || $node instanceof Unset_;
  }

  /**
   * Gets write targets from an AST write node.
   *
   * @return list<Expr>
   *   Expressions targeted by the write node.
   */
  private static function getWriteTargets(Node $node): array {
    if (
      $node instanceof Assign
      || $node instanceof AssignRef
      || $node instanceof AssignOp
      || $node instanceof PreInc
      || $node instanceof PostInc
      || $node instanceof PreDec
      || $node instanceof PostDec
    ) {
      return [$node->var];
    }

    if ($node instanceof Unset_) {
      return array_values($node->vars);
    }

    return [];
  }

  /**
   * Determines whether an expression targets a named $this property.
   */
  private static function matchesProperty(
    Expr $expression,
    string $property_name,
  ): bool {
    while ($expression instanceof ArrayDimFetch) {
      $expression = $expression->var;
    }

    return $expression instanceof PropertyFetch
      && $expression->var instanceof Variable
      && $expression->var->name === 'this'
      && $expression->name instanceof Identifier
      && $expression->name->toString() === $property_name;
  }

}
