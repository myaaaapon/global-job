<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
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
     * @return list<IdentifierRuleError>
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
            if ($token[0] === T_COMMENT) {
                $messages[] = 'Use a /** */ comment instead of: ' . trim($text);
            }
            /** 文中の === や表の区切りは対象にせず、行頭の装飾だけを見る */
            if (preg_match('/^[ \t\/*#]*\|?[ \t]*[=\-]{3,}+(?![ \t]*\|)/m', $text)) {
                $messages[] = 'Comment contains a decorative separator.';
            }
            if (preg_match('/@(?:param|return|var|throws|property(?:-read|-write)?)\s+\{/', $text)) {
                $messages[] = 'PHPDoc type must not be wrapped in braces.';
            }
            foreach ($token[0] === T_DOC_COMMENT ? $this->types($text) : [] as $type) {
                if (preg_match('/(?<![\w\\\\])\\\\[A-Za-z_]/', $type)) {
                    $messages[] = 'Import the class with use instead of a fully qualified name in PHPDoc: ' . $type;
                }
            }

            foreach ($messages as $message) {
                $errors[] = RuleErrorBuilder::message($message)->line($line)->identifier('globalJob.commentStyle')->build();
            }
        }

        return $errors;
    }

    /**
     * PHPDoc のタグから型の部分だけを取り出します。説明文の中の \ を対象にしないためです。
     * 型は、括弧の外で空白が現れるまでです。ただし : | & , の直後の空白と、| & の直前の空白は型の続きとみなします。
     *
     * @param string $docComment
     * @return string[]
     */
    private function types(string $docComment): array
    {
        $body = (string) preg_replace(['/^[ \t]*\*(?!\/)/m', '/\*\/$/'], '', $docComment);
        preg_match_all(
            '/@(?:phpstan-)?(?:param|return|var|throws|property(?:-read|-write)?|mixin|method|extends|implements)\s+/',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        $types = [];
        foreach ($matches[0] as [$tag, $offset]) {
            $type = '';
            $depth = 0;
            for ($i = $offset + strlen($tag); $i < strlen($body); $i++) {
                $char = $body[$i];
                /** method タグは戻り値の型のあとに引数の型が続くため、行末まで見る */
                $ends = strpos($tag, '@method') === 0
                    ? $char === "\n"
                    : ctype_space($char)
                        && !preg_match('/[:|&,]$/', rtrim($type))
                        && !preg_match('/\G\s*[|&]/', $body, $unused, 0, $i);
                if ($depth === 0 && $ends) {
                    break;
                }
                $depth += substr_count('<([{', $char) - substr_count('>)]}', $char);
                $type .= $char;
            }
            $types[] = trim($type);
        }

        return $types;
    }
}
