<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional\Documentation;

use Fureev\Trees\Collection;
use Fureev\Trees\Config\Attribute;
use Fureev\Trees\Config\AttributeType;
use Fureev\Trees\Config\Builder;
use Fureev\Trees\Config\FieldType;
use Fureev\Trees\Database\Migrate;
use Fureev\Trees\Exceptions;
use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Table;
use Fureev\Trees\UseTree;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpToken;

/**
 * The code of an example, made to check what it says about itself.
 *
 * `$a->isRoot();   // => true` has to give what the comment says, and `$a->save();   // throws X` has
 * to be refused with that very exception and leave the table alone.
 */
final class Example
{
    /** What an example may use without importing it, since a page says it once at most. */
    private const array KNOWN = [
        Attribute::class,
        AttributeType::class,
        Blueprint::class,
        Builder::class,
        Collection::class,
        DB::class,
        Exceptions\DeleteRootException::class,
        Exceptions\DeletedNodeHasChildrenException::class,
        Exceptions\Exception::class,
        Exceptions\NotSupportedException::class,
        Exceptions\TreeNeedValueException::class,
        Exceptions\UniqueRootException::class,
        Exceptions\UnsavedNodeException::class,
        FieldType::class,
        HealthyChecker::class,
        Migrate::class,
        Model::class,
        ModelNotFoundException::class,
        Models\Category::class,
        Models\Menu::class,
        Models\Page::class,
        Models\Product::class,
        QueryException::class,
        Schema::class,
        SoftDeletes::class,
        Table::class,
        UniqueConstraintViolationException::class,
        UseTree::class,
    ];

    /**
     * @param string $namespace one of its own, so that two pages may each define a `Category`
     * @param list<string> $defined the classes that the examples before this one have defined
     */
    public static function compile(string $code, string $namespace, array $defined = []): string
    {
        $defined = array_merge($defined, self::definedIn($code));
        $imports = [];

        foreach (self::KNOWN as $class) {
            $name = array_last(explode('\\', $class));

            if (!in_array($name, $defined, true) && preg_match("/^use [^;]*\b$name\b[^;]*;/m", $code) !== 1) {
                $imports[] = "use $class;";
            }
        }

        $statements = array_map(self::check(...), self::statements($code));

        return "<?php\n\nnamespace $namespace;\n\n" . implode("\n", $imports) . "\n\n" .
            implode("\n", $statements) . "\n\nreturn get_defined_vars();\n";
    }

    /**
     * @return list<string>
     */
    public static function definedIn(string $code): array
    {
        preg_match_all('/^(?:final |abstract )?(?:class|trait|enum) (\w+)/m', $code, $matches);

        return $matches[1];
    }

    /**
     * @return list<array{string, string}> each statement with the comment that follows it on the line
     */
    private static function statements(string $code): array
    {
        $statements = [];
        $text       = '';
        $depth      = 0;
        $tokens     = PhpToken::tokenize("<?php $code");
        $count      = count($tokens);

        for ($i = 1; $i < $count; $i++) {
            $token  = $tokens[$i];
            $text  .= $token->text;
            $depth += match (true) {
                $token->is(['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE]) => 1,
                $token->is([')', ']', '}']) => -1,
                default => 0,
            };

            if ($depth > 0 || !($token->is(';') || ($token->is('}') && self::isEnd($tokens, $i)))) {
                continue;
            }

            $comment = '';
            $isSpace = ($tokens[($i + 1)] ?? null)?->is(T_WHITESPACE) && !str_contains($tokens[($i + 1)]->text, "\n");
            $next    = ($i + ($isSpace ? 2 : 1));

            if (($tokens[$next] ?? null)?->is(T_COMMENT)) {
                $comment = $tokens[$next]->text;
                $i       = $next;
            }

            $statements[] = [
                $text,
                $comment,
            ];
            $text         = '';
        }

        return $statements;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function isEnd(array $tokens, int $at): bool
    {
        do {
            $at++;
        } while (($tokens[$at] ?? null)?->is([T_WHITESPACE, T_COMMENT]));

        $goesOn = [
            ';',
            ',',
            ')',
            ']',
            '(',
            T_OBJECT_OPERATOR,
            T_ELSE,
            T_ELSEIF,
            T_CATCH,
            T_FINALLY,
            T_WHILE,
        ];

        return !($tokens[$at] ?? null)?->is($goesOn);
    }

    /**
     * @param array{string, string} $statement
     */
    private static function check(array $statement): string
    {
        [
            $text,
            $comment,
        ] = $statement;

        if (preg_match('~^// (=>|throws) (.+)$~', $comment, $match) !== 1) {
            return $text;
        }

        // What stands above the statement stays there: a comment would swallow the call.
        preg_match('~^((?:\s+|//[^\n]*\n)*)(.+);$~s', $text, $parts);

        $source = var_export(trim($parts[2]), true);

        return $match[1] === '=>'
            ? "$parts[1]\$check->gives({$match[2]}, $parts[2], $source);"
            : "$parts[1]\$check->refuses($match[2]::class, fn() => $parts[2], $source);";
    }
}
