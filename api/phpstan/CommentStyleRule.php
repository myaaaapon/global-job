<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * AGENTS.md の「コメント」の規約のうち、機械で判定できるものを報告します。
 *
 * @implements Rule<FileNode>
 */
class CommentStyleRule implements Rule
{
    /**
     * @return string
     */
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @param Node $node
     * @param Scope $scope
     * @return array<int, \PHPStan\Rules\RuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        foreach (token_get_all((string) file_get_contents($scope->getFile())) as $token) {
            if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            [, $text, $line] = $token;
            $messages = [];

            /** 本文をメッセージに含めるのは、baseline に記録した既存のコメントと新しいコメントを区別するため */
            if (strpos($text, '/*') !== 0) {
                $messages[] = 'Use a /** */ comment instead of: ' . trim($text);
            }
            if (preg_match('/={3,}|-{3,}/', $text)) {
                $messages[] = 'Comment contains a decorative separator.';
            }
            if (preg_match('/@(?:param|return|var|throws|property(?:-read|-write)?)\s+\{/', $text)) {
                $messages[] = 'PHPDoc type must not be wrapped in braces.';
            }

            foreach ($messages as $message) {
                $errors[] = RuleErrorBuilder::message($message)->line($line)->build();
            }
        }

        return $errors;
    }
}
