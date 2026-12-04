<?php

declare(strict_types=1);

namespace DrupalQualityTools\Sniffs\ControlStructures;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Disallows the else and elseif keywords.
 */
class DisallowElseSniff implements Sniff {

  /**
   * {@inheritdoc}
   */
  public function register(): array {
    return [
      T_ELSE,
      T_ELSEIF,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function process(File $phpcsFile, int $stackPtr): void {
    $tokens = $phpcsFile->getTokens();
    $is_else_if = $tokens[$stackPtr]['code'] === T_ELSEIF;
    $keyword = $is_else_if ? 'elseif' : 'else';
    $error = sprintf(
      'The %s keyword is disallowed; return early or extract a method.',
      $keyword
    );
    $code = $is_else_if ? 'ElseIfFound' : 'ElseFound';

    $phpcsFile->addError($error, $stackPtr, $code);
  }

}
