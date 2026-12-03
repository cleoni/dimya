<?php
declare(strict_types=1);

namespace Dimx;

/**
 * Unified SmallBasic expression tokenizer and recursive-descent parser/evaluator.
 *
 * Mirrors DimensioneX DimxParser::evalExpression() by parsing every expression
 * (conditions, assignments, Return statements, function arguments, and commands)
 * through a single grammar and operator-precedence hierarchy:
 *
 *   1. OR                         (lowest, short-circuiting boolean)
 *   2. AND                        (short-circuiting boolean)
 *   3. NOT                        (prefix boolean negation: Not expr / Not(expr))
 *   4. =, <>, ><, !=, <=, >=, <, > (comparisons)
 *   5. &                          (unconditional string concatenation)
 *   6. +, -                       (addition / string concat, subtraction; left-assoc)
 *   7. *, /, Mod                  (multiplication, division, modulo; left-assoc)
 *   8. Unary -, +                 (numeric negation / identity)
 *   9. ^                          (exponentiation)
 *  10. Postfix .prop, .m(), ()    (arbitrary chaining of member access, methods, indexing)
 *  11. Primary                    (literals, identifiers, fn(...), parenthesized expr)
 *
 * Unrecognized syntax raises a RuntimeException rather than silently returning
 * raw source text as a string literal.
 */
class ExpressionParser
{
    private ActionsRunner $runner;
    private string $source;

    /** @var array<int, array{type:string, value:mixed, raw:string, start:int, end:int}> */
    private array $tokens = [];
    private int $pos = 0;

    public function __construct(ActionsRunner $runner, string $source)
    {
        $this->runner = $runner;
        $this->source = $source;
    }

    /**
     * Tokenize, parse, and evaluate a SmallBasic expression.
     */
    public static function evaluate(ActionsRunner $runner, string $expr): mixed
    {
        $trimmed = trim($expr);
        if ($trimmed === '') {
            return '';
        }

        $parser = new self($runner, $trimmed);
        $parser->tokens = $parser->tokenize($trimmed);
        $parser->pos = 0;

        $ast = $parser->parseOr();

        $eof = $parser->peek();
        if ($eof['type'] !== 'EOF') {
            if ($eof['type'] === 'RPAREN') {
                throw new \RuntimeException("Syntax error: unbalanced parentheses in expression '{$trimmed}'");
            }
            throw new \RuntimeException("Syntax error: unexpected token '{$eof['raw']}' in expression '{$trimmed}'");
        }

        return $parser->evalNode($ast);
    }

    /**
     * Tokenize a SmallBasic expression into a flat token stream.
     *
     * @return array<int, array{type:string, value:mixed, raw:string, start:int, end:int}>
     */
    private function tokenize(string $s): array
    {
        $tokens = [];
        $len = strlen($s);
        $i = 0;

        while ($i < $len) {
            $ch = $s[$i];

            // Skip whitespace
            if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n") {
                $i++;
                continue;
            }

            // Quoted string literal: "..." or '...'
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $start = $i;
                $i++;
                $closed = false;
                while ($i < $len) {
                    if ($s[$i] === '\\' && $i + 1 < $len) {
                        $i += 2;
                        continue;
                    }
                    if ($s[$i] === $quote) {
                        $i++;
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    throw new \RuntimeException("Syntax error: unterminated string literal in expression '{$s}'");
                }
                $raw = substr($s, $start, $i - $start);
                $tokens[] = [
                    'type'  => 'STRING',
                    'value' => substr($raw, 1, -1),
                    'raw'   => $raw,
                    'start' => $start,
                    'end'   => $i,
                ];
                continue;
            }

            // Number literal: 123, 12.34, or .5 (only when '.' is not member access)
            $prevType = !empty($tokens) ? $tokens[count($tokens) - 1]['type'] : null;
            $isLeadingDotNumber = ($ch === '.' && $i + 1 < $len && ctype_digit($s[$i + 1])
                && $prevType !== 'IDENT' && $prevType !== 'RPAREN');

            if (ctype_digit($ch) || $isLeadingDotNumber) {
                $start = $i;
                $hasDot = ($ch === '.');
                $i++;
                while ($i < $len) {
                    if (ctype_digit($s[$i])) {
                        $i++;
                    } elseif ($s[$i] === '.' && !$hasDot && $i + 1 < $len && ctype_digit($s[$i + 1])) {
                        $hasDot = true;
                        $i++;
                    } else {
                        break;
                    }
                }
                $raw = substr($s, $start, $i - $start);
                $tokens[] = [
                    'type'  => 'NUMBER',
                    'value' => $hasDot ? (float)$raw : (int)$raw,
                    'raw'   => $raw,
                    'start' => $start,
                    'end'   => $i,
                ];
                continue;
            }

            // Identifier or keyword (including $WORLD, $OWNER, $AGENT, $TARGET)
            if (ctype_alpha($ch) || $ch === '_' || ($ch === '$' && $i + 1 < $len && (ctype_alpha($s[$i + 1]) || $s[$i + 1] === '_'))) {
                $start = $i;
                $i++;
                while ($i < $len && (ctype_alnum($s[$i]) || $s[$i] === '_')) {
                    $i++;
                }
                $raw = substr($s, $start, $i - $start);
                $tokens[] = [
                    'type'  => 'IDENT',
                    'value' => $raw,
                    'raw'   => $raw,
                    'start' => $start,
                    'end'   => $i,
                ];
                continue;
            }

            // Two-character comparison operators
            if ($i + 1 < $len) {
                $two = substr($s, $i, 2);
                if ($two === '<>' || $two === '><' || $two === '!=' || $two === '<=' || $two === '>=') {
                    $tokens[] = [
                        'type'  => 'OP',
                        'value' => $two,
                        'raw'   => $two,
                        'start' => $i,
                        'end'   => $i + 2,
                    ];
                    $i += 2;
                    continue;
                }
            }

            // Parentheses and comma
            if ($ch === '(') {
                $tokens[] = ['type' => 'LPAREN', 'value' => '(', 'raw' => '(', 'start' => $i, 'end' => $i + 1];
                $i++;
                continue;
            }
            if ($ch === ')') {
                $tokens[] = ['type' => 'RPAREN', 'value' => ')', 'raw' => ')', 'start' => $i, 'end' => $i + 1];
                $i++;
                continue;
            }
            if ($ch === ',') {
                $tokens[] = ['type' => 'COMMA', 'value' => ',', 'raw' => ',', 'start' => $i, 'end' => $i + 1];
                $i++;
                continue;
            }

            // Single-character operators
            if (str_contains('=<>+-*/^&.', $ch)) {
                $tokens[] = ['type' => 'OP', 'value' => $ch, 'raw' => $ch, 'start' => $i, 'end' => $i + 1];
                $i++;
                continue;
            }

            throw new \RuntimeException("Syntax error: unexpected character '{$ch}' in expression '{$s}'");
        }

        $tokens[] = ['type' => 'EOF', 'value' => '', 'raw' => '', 'start' => $len, 'end' => $len];
        return $tokens;
    }

    /**
     * @return array{type:string, value:mixed, raw:string, start:int, end:int}
     */
    private function peek(int $offset = 0): array
    {
        $idx = $this->pos + $offset;
        if ($idx >= count($this->tokens)) {
            return $this->tokens[count($this->tokens) - 1];
        }
        return $this->tokens[$idx];
    }

    /**
     * @return array{type:string, value:mixed, raw:string, start:int, end:int}
     */
    private function consume(): array
    {
        $tok = $this->peek();
        if ($this->pos < count($this->tokens) - 1) {
            $this->pos++;
        }
        return $tok;
    }

    private function isKeyword(string $kw, int $offset = 0): bool
    {
        $tok = $this->peek($offset);
        return $tok['type'] === 'IDENT' && strcasecmp((string)$tok['value'], $kw) === 0;
    }

    private function isOp(string ...$ops): bool
    {
        $tok = $this->peek();
        return $tok['type'] === 'OP' && in_array($tok['value'], $ops, true);
    }

    /**
     * Consume a balanced (...) group starting at the current LPAREN token
     * and return the raw substring inside the parentheses.
     */
    private function consumeBalancedParenRaw(): string
    {
        $lparen = $this->consume(); // '('
        $depth = 1;
        $innerStart = $lparen['end'];

        while (true) {
            $tok = $this->peek();
            if ($tok['type'] === 'EOF') {
                throw new \RuntimeException("Syntax error: unbalanced parentheses in expression '{$this->source}'");
            }
            $this->consume();
            if ($tok['type'] === 'LPAREN') {
                $depth++;
            } elseif ($tok['type'] === 'RPAREN') {
                $depth--;
                if ($depth === 0) {
                    return trim(substr($this->source, $innerStart, $tok['start'] - $innerStart));
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // Recursive-descent parser (produces lightweight AST arrays)
    // -------------------------------------------------------------------------

    private function parseOr(): array
    {
        $left = $this->parseAnd();
        while ($this->isKeyword('OR')) {
            $this->consume();
            $right = $this->parseAnd();
            $left = ['type' => 'BINARY', 'op' => 'OR', 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseAnd(): array
    {
        $left = $this->parseNot();
        while ($this->isKeyword('AND')) {
            $this->consume();
            $right = $this->parseNot();
            $left = ['type' => 'BINARY', 'op' => 'AND', 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseNot(): array
    {
        if ($this->isKeyword('NOT')) {
            // If followed by '(', let parsePrimary handle Not(expr) as the built-in function
            // (preserving 1/0 integer return and Not() empty-arg semantics), then allow postfix chaining.
            if ($this->peek(1)['type'] === 'LPAREN') {
                return $this->parseComparison();
            }
            $this->consume();
            $operand = $this->parseNot();
            return ['type' => 'UNARY', 'op' => 'NOT', 'operand' => $operand];
        }
        return $this->parseComparison();
    }

    private function parseComparison(): array
    {
        $left = $this->parseConcat();
        while ($this->isOp('=', '<>', '><', '!=', '<=', '>=', '<', '>')) {
            $op = (string)$this->consume()['value'];
            $right = $this->parseConcat();
            $left = ['type' => 'BINARY', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseConcat(): array
    {
        $left = $this->parseAdditive();
        while ($this->isOp('&')) {
            $this->consume();
            $right = $this->parseAdditive();
            $left = ['type' => 'BINARY', 'op' => '&', 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseAdditive(): array
    {
        $left = $this->parseMultiplicative();
        while ($this->isOp('+', '-')) {
            $op = (string)$this->consume()['value'];
            $right = $this->parseMultiplicative();
            $left = ['type' => 'BINARY', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseMultiplicative(): array
    {
        $left = $this->parseUnary();
        while ($this->isOp('*', '/') || $this->isKeyword('MOD')) {
            $tok = $this->consume();
            $op = ($tok['type'] === 'IDENT') ? 'MOD' : (string)$tok['value'];
            $right = $this->parseUnary();
            $left = ['type' => 'BINARY', 'op' => $op, 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parseUnary(): array
    {
        if ($this->isOp('-', '+')) {
            $op = (string)$this->consume()['value'];
            $operand = $this->parseUnary();
            return ['type' => 'UNARY', 'op' => $op, 'operand' => $operand];
        }
        return $this->parsePower();
    }

    private function parsePower(): array
    {
        $left = $this->parsePostfix();
        if ($this->isOp('^')) {
            $this->consume();
            // Right-recursive via parseUnary so 2 ^ -1 and 2 ^ 3 ^ 2 work cleanly
            $right = $this->parseUnary();
            return ['type' => 'BINARY', 'op' => '^', 'left' => $left, 'right' => $right];
        }
        return $left;
    }

    private function parsePostfix(): array
    {
        $node = $this->parsePrimary();

        while (true) {
            if ($this->isOp('.')) {
                $this->consume();
                $propTok = $this->peek();
                if ($propTok['type'] !== 'IDENT') {
                    throw new \RuntimeException(
                        "Syntax error: expected property or method name after '.' in expression '{$this->source}'"
                    );
                }
                $prop = (string)$this->consume()['value'];

                if ($this->peek()['type'] === 'LPAREN') {
                    $argStr = $this->consumeBalancedParenRaw();
                    $node = [
                        'type'   => 'MEMBER_CALL',
                        'target' => $node,
                        'prop'   => $prop,
                        'argStr' => $argStr,
                    ];
                } else {
                    $node = [
                        'type'   => 'MEMBER_GET',
                        'target' => $node,
                        'prop'   => $prop,
                    ];
                }
            } elseif ($this->peek()['type'] === 'LPAREN') {
                $this->consume(); // '('
                $keyNode = $this->parseOr();
                if ($this->peek()['type'] !== 'RPAREN') {
                    throw new \RuntimeException("Syntax error: unbalanced parentheses in expression '{$this->source}'");
                }
                $this->consume(); // ')'
                $node = [
                    'type'   => 'INDEX',
                    'target' => $node,
                    'key'    => $keyNode,
                ];
            } else {
                break;
            }
        }

        return $node;
    }

    private function parsePrimary(): array
    {
        $tok = $this->peek();

        if ($tok['type'] === 'STRING') {
            $this->consume();
            return ['type' => 'LITERAL', 'value' => $tok['value'], 'isString' => true];
        }

        if ($tok['type'] === 'NUMBER') {
            $this->consume();
            return ['type' => 'LITERAL', 'value' => $tok['value'], 'isString' => false];
        }

        if ($tok['type'] === 'LPAREN') {
            $this->consume();
            $inner = $this->parseOr();
            if ($this->peek()['type'] !== 'RPAREN') {
                throw new \RuntimeException("Syntax error: unbalanced parentheses in expression '{$this->source}'");
            }
            $this->consume();
            return $inner;
        }

        if ($tok['type'] === 'IDENT') {
            $name = (string)$this->consume()['value'];

            // Function call or array/set indexing: fn(...)
            if ($this->peek()['type'] === 'LPAREN') {
                $argStr = $this->consumeBalancedParenRaw();
                return ['type' => 'CALL', 'name' => $name, 'argStr' => $argStr];
            }

            $upper = strtoupper($name);
            if ($upper === 'TRUE') {
                return ['type' => 'LITERAL', 'value' => true, 'isString' => false];
            }
            if ($upper === 'FALSE') {
                return ['type' => 'LITERAL', 'value' => false, 'isString' => false];
            }
            if ($upper === 'NULL') {
                return ['type' => 'LITERAL', 'value' => null, 'isString' => false];
            }

            return ['type' => 'IDENT', 'name' => $name];
        }

        if ($tok['type'] === 'RPAREN') {
            throw new \RuntimeException("Syntax error: unbalanced parentheses in expression '{$this->source}'");
        }

        throw new \RuntimeException("Syntax error: unexpected token '{$tok['raw']}' in expression '{$this->source}'");
    }

    // -------------------------------------------------------------------------
    // AST Evaluator
    // -------------------------------------------------------------------------

    private function evalNode(array $node): mixed
    {
        switch ($node['type']) {
            case 'LITERAL':
                return $node['value'];

            case 'IDENT':
                return $this->runner->resolveIdentifier($node['name']);

            case 'CALL':
                return $this->runner->evalFunctionOrArrayCall($node['name'], $node['argStr']);

            case 'MEMBER_GET':
                $target = $this->evalNode($node['target']);
                return $this->runner->evalMemberProperty($target, $node['prop']);

            case 'MEMBER_CALL':
                $target = $this->evalNode($node['target']);
                return $this->runner->evalMemberCall($target, $node['prop'], $node['argStr']);

            case 'INDEX':
                $target = $this->evalNode($node['target']);
                $key = $this->evalNode($node['key']);
                return $this->runner->evalIndexLookup($target, $key);

            case 'UNARY':
                $val = $this->evalNode($node['operand']);
                if ($node['op'] === 'NOT') {
                    return !(bool)$val;
                }
                if ($node['op'] === '-') {
                    if (is_numeric($val)) {
                        return -$val;
                    }
                    if (is_bool($val)) {
                        return $val ? -1 : 0;
                    }
                    return 0;
                }
                if ($node['op'] === '+') {
                    return self::toNumber($val);
                }
                return $val;

            case 'BINARY':
                return $this->evalBinary($node);
        }

        return null;
    }

    private function evalBinary(array $node): mixed
    {
        $op = $node['op'];

        // Short-circuiting logical operators
        if ($op === 'OR') {
            if ((bool)$this->evalNode($node['left'])) {
                return true;
            }
            return (bool)$this->evalNode($node['right']);
        }
        if ($op === 'AND') {
            if (!(bool)$this->evalNode($node['left'])) {
                return false;
            }
            return (bool)$this->evalNode($node['right']);
        }

        $left = $this->evalNode($node['left']);
        $right = $this->evalNode($node['right']);

        // Unconditional string concatenation '&'
        if ($op === '&') {
            return ActionsRunner::formatValue($left) . ActionsRunner::formatValue($right);
        }

        // Comparison operators
        if ($op === '=' || $op === '<>' || $op === '><' || $op === '!=') {
            $eq = ActionsRunner::compareEquality($left, $right);
            return ($op === '=') ? $eq : !$eq;
        }
        if ($op === '<=' || $op === '>=' || $op === '<' || $op === '>') {
            if ($left instanceof DimxObject) {
                $left = $left->id;
            }
            if ($right instanceof DimxObject) {
                $right = $right->id;
            }
            if ($left === null && is_numeric($right)) {
                $left = 0;
            } elseif ($right === null && is_numeric($left)) {
                $right = 0;
            }
            return match ($op) {
                '<=' => ($left <= $right),
                '>=' => ($left >= $right),
                '<'  => ($left < $right),
                '>'  => ($left > $right),
            };
        }

        // Additive '+' (numeric addition or string concatenation)
        if ($op === '+') {
            $leftIsStringExpr = self::isStringOriginNode($node['left'], $left);
            if (!$leftIsStringExpr && self::isCanonicalNum($left) && is_numeric($right)) {
                return $left + $right;
            }
            return ActionsRunner::formatValue($left) . ActionsRunner::formatValue($right);
        }

        // Arithmetic operators: -, *, /, Mod, ^
        $lNum = self::toNumber($left);
        $rNum = self::toNumber($right);

        return match ($op) {
            '-'   => $lNum - $rNum,
            '*'   => $lNum * $rNum,
            '/'   => $rNum != 0 ? $lNum / $rNum : 0,
            'MOD' => $rNum != 0 ? ((is_int($lNum) && is_int($rNum)) ? ($lNum % $rNum) : fmod((float)$lNum, (float)$rNum)) : 0,
            '^'   => pow($lNum, $rNum),
            default => 0,
        };
    }

    private static function isCanonicalNum(mixed $v): bool
    {
        return is_int($v) || is_float($v)
            || (is_string($v) && is_numeric($v) && (string)(0 + $v) === $v);
    }

    private static function isStringOriginNode(array $node, mixed $val): bool
    {
        if (!is_string($val)) {
            return false;
        }
        if ($node['type'] === 'LITERAL' && !empty($node['isString'])) {
            return true;
        }
        if ($node['type'] === 'BINARY' && ($node['op'] === '&' || $node['op'] === '+')) {
            return true;
        }
        return false;
    }

    private static function toNumber(mixed $v): int|float
    {
        if (is_int($v) || is_float($v)) {
            return $v;
        }
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        if (is_numeric($v)) {
            return str_contains((string)$v, '.') ? (float)$v : (int)$v;
        }
        return 0;
    }
}
