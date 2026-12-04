<?php

declare(strict_types=1);

namespace SanderVanCamp\DrupalQualityTools\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use SanderVanCamp\DrupalQualityTools\PHPStan\Collectors\ClassDeclarationCollector;

/**
 * Requires concrete classes without known subclasses to be final.
 *
 * @implements \PHPStan\Rules\Rule<\PHPStan\Node\CollectedDataNode>
 */
final class ClassShouldBeFinalRule implements Rule {

  /**
   * {@inheritdoc}
   */
  public function getNodeType(): string {
    return CollectedDataNode::class;
  }

  /**
   * {@inheritdoc}
   */
  public function processNode(Node $node, Scope $scope): array {
    $parent_names = [];
    $classes = [];
    foreach ($node->get(ClassDeclarationCollector::class) as $file => $declarations) {
      foreach ($declarations as $declaration) {
        if ($declaration['parent'] !== NULL) {
          $parent_names[strtolower($declaration['parent'])] = TRUE;
        }

        if (!$declaration['reportable'] || $declaration['name'] === NULL) {
          continue;
        }

        $classes[] = [
          'file' => $file,
          'line' => $declaration['line'],
          'name' => $declaration['name'],
        ];
      }
    }

    $errors = [];
    foreach ($classes as $class) {
      if (isset($parent_names[strtolower($class['name'])])) {
        continue;
      }

      $errors[] = RuleErrorBuilder::message(sprintf(
        'Class %s has no known subclasses and should be declared final.',
        $class['name']
      ))
        ->file($class['file'])
        ->line($class['line'])
        ->identifier('drupalQualityTools.classShouldBeFinal')
        ->build();
    }

    return $errors;
  }

}
