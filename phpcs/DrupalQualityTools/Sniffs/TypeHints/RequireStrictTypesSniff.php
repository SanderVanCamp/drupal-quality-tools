<?php

declare(strict_types=1);

namespace DrupalQualityTools\Sniffs\TypeHints;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * Requires declare(strict_types=1) in every PHP file.
 */
final class RequireStrictTypesSniff implements Sniff {

  /**
   * {@inheritdoc}
   */
  public function register(): array {
    return [T_OPEN_TAG];
  }

  /**
   * {@inheritdoc}
   */
  public function process(File $phpcsFile, int $stackPtr): void {
    if ($phpcsFile->findPrevious(T_OPEN_TAG, $stackPtr - 1) !== FALSE) {
      return;
    }

    if ($phpcsFile->findPrevious(T_INLINE_HTML, $stackPtr - 1) !== FALSE) {
      // Strict types cannot be declared after inline template output.
      return;
    }

    $tokens = $phpcsFile->getTokens();
    $next = $phpcsFile->findNext(
      Tokens::EMPTY_TOKENS,
      $stackPtr + 1,
      NULL,
      TRUE
    );

    if ($next !== FALSE && $tokens[$next]['code'] === T_DECLARE) {
      $strict_types = $phpcsFile->findNext(
        T_STRING,
        $tokens[$next]['parenthesis_opener'] + 1,
        $tokens[$next]['parenthesis_closer']
      );

      if (
        $strict_types !== FALSE
        && $tokens[$strict_types]['content'] === 'strict_types'
      ) {
        $value = $phpcsFile->findNext(
          T_LNUMBER,
          $strict_types + 1,
          $tokens[$next]['parenthesis_closer']
        );

        if ($value !== FALSE && $tokens[$value]['content'] === '1') {
          return;
        }
      }
    }

    $phpcsFile->addError(
      'Missing declare(strict_types=1).',
      $stackPtr,
      'MissingStrictTypes'
    );
  }

}
