<?php
declare(strict_types=1);

namespace Dimx;

/**
 * Thrown when SmallBasic script execution exceeds the configured wall-clock timeout
 * or maximum recursion depth.
 */
class ScriptTimeoutException extends \RuntimeException {}

/**
 * ActionsRunner
 *
 * Evaluates and executes game event actions and DimensioneX script instructions
 * (SetPanel, Speak, Broadcast, Move, Goal, property assignments, If/End_If).
 */
class ActionsRunner
{
    /** Maximum allowed wall-clock time (ms) for a single top-level script execution. */
    public static int $scriptTimeoutMs = 6000;

    /** Maximum allowed nested script/event call depth before aborting. */
    public static int $maxCallDepth = 100;

    /**
     * Complete catalog of built-in SmallBasic system function names (case-insensitive).
     * Defining a custom Function, Sub, or unqualified Event with any of these names triggers a load error.
     *
     * @var array<int, string>
     */
    public const BUILTIN_FUNCTIONS = [
        'Abs', 'Asc', 'Chr', 'containsType', 'Copy', 'Exists', 'ExistScript', 'Format',
        'gameInfo', 'getCharactersByName', 'getCharactersIn', 'getContainedType', 'getItemsIn', 'getLinksFrom',
        'getObject', 'getObjectsSubtype', 'getObjectsType', 'getPlayerProperties',
        'getPlayersIn', 'getRooms', 'getRoomsFrom', 'getSetting', 'getTime', 'HttpFetch',
        'InStr', 'InStrCount', 'Int', 'IsCharacter', 'IsItem', 'IsPlayer', 'IsRoom',
        'LCase', 'Left', 'Len', 'Log', 'MainType', 'Mid', 'NewArray', 'NewCharacter',
        'NewImage', 'NewItem', 'NewLink', 'NewRoom', 'NewSet', 'NOT', 'PanelHtml',
        'Replace', 'Right', 'Rnd', 'RndInt', 'RndSet', 'Round', 'SetContainsKey',
        'SetIndexOf', 'SetKey', 'SetKeys', 'SetLen', 'Split', 'Sqr', 'UCase', 'Urlencode',
    ];

    /**
     * Check whether an unqualified script identifier collides with a built-in SmallBasic function.
     */
    public static function isBuiltinFunction(string $name): bool
    {
        $trimmed = trim($name);
        if ($trimmed === '' || str_contains($trimmed, '.')) {
            return false;
        }
        static $lookup = null;
        if ($lookup === null) {
            $lookup = [];
            foreach (self::BUILTIN_FUNCTIONS as $fn) {
                $lookup[strtolower($fn)] = true;
            }
        }
        return isset($lookup[strtolower($trimmed)]);
    }

    private static ?float $executionDeadlineMs = null;
    private static int $executionDepth = 0;

    /**
     * Marks the start of a script or event execution, arming the deadline on the outermost call.
     *
     * @return bool True if this call is the outermost execution frame.
     */
    public static function beginExecution(): bool
    {
        $isOuter = (self::$executionDepth === 0);
        if ($isOuter && self::$scriptTimeoutMs > 0) {
            self::$executionDeadlineMs = (microtime(true) * 1000.0) + self::$scriptTimeoutMs;
        }
        self::$executionDepth++;
        return $isOuter;
    }

    /**
     * Marks the end of a script or event execution, clearing the deadline when the outermost call exits.
     */
    public static function endExecution(bool $isOuter): void
    {
        if (self::$executionDepth > 0) {
            self::$executionDepth--;
        }
        if ($isOuter || self::$executionDepth === 0) {
            self::$executionDeadlineMs = null;
        }
    }

    /**
     * Preemptively aborts script execution if the wall-clock deadline or max call depth is exceeded.
     *
     * @throws ScriptTimeoutException
     */
    public static function checkExecutionLimits(?World $world = null, string $fileShort = '', int $currLine = 0): void
    {
        $loc = ($fileShort !== '' && $currLine > 0) ? " in {$fileShort}({$currLine})" : '';
        if (self::$executionDepth > self::$maxCallDepth) {
            throw new ScriptTimeoutException("Script recursion depth exceeded (" . self::$maxCallDepth . "){$loc}");
        }
        if (self::$executionDeadlineMs !== null && (microtime(true) * 1000.0) >= self::$executionDeadlineMs) {
            throw new ScriptTimeoutException("Script execution timeout exceeded (" . self::$scriptTimeoutMs . " ms){$loc}");
        }
    }
    protected World $world;
    protected ?DimxObject $owner = null;
    protected mixed $agent = null;
    protected mixed $target = null;
    protected array $input = [];
    public array $localVars = [];

    protected bool $hasReturned = false;
    protected mixed $returnValue = true;
    protected mixed $defaultResult = true;

    public string $fileShort = '';
    public int $startLine = 0;
    public int $currLine = 0;
    public string $fileName = '';
    public int $stackLevel = 0;

    public function __construct(
        World $world,
        ?DimxObject $owner = null,
        mixed $agent = null,
        mixed $target = null,
        array $input = [],
        mixed $defaultResult = true,
        string $fileShort = '',
        int $startLine = 0,
        string $fileName = '',
        int $stackLevel = 0
    ) {
        $this->world = $world;
        $this->owner = $owner;
        $this->agent = $agent;
        $this->target = $target;
        $this->input = $input;
        $this->defaultResult = $defaultResult;
        $this->fileShort = $fileShort;
        $this->startLine = $startLine;
        $this->currLine = $startLine;
        $this->fileName = $fileName;
        $this->stackLevel = $stackLevel;
    }

    public function setLocalVar(string $name, mixed $val): void
    {
        $this->localVars[$name] = $val;
    }

    public function getLocalVar(string $name): mixed
    {
        return $this->localVars[$name] ?? null;
    }

    public function setVariable(string $name, mixed $val, bool $isDim = false): void
    {
        if ($isDim || array_key_exists($name, $this->localVars)) {
            $this->localVars[$name] = $val;
            return;
        }

        if ($this->world !== null) {
            $this->world->setProperty($name, $val);
            if (property_exists($this->world, $name) && $val !== null) {
                $rp = new \ReflectionProperty($this->world, $name);
                $rt = $rp->getType();
                if ($rt === null || !($rt instanceof \ReflectionNamedType) || $rt->isBuiltin() === false || get_debug_type($val) === $rt->getName()) {
                    $this->world->{$name} = $val;
                }
            }
        }
    }

    public function getVariable(string $name): mixed
    {
        if (array_key_exists($name, $this->localVars)) {
            return $this->localVars[$name];
        }
        if (strcasecmp($name, 'input') === 0) {
            return $this->input;
        }
        if ($this->world !== null) {
            if ($this->world->hasProperty($name)) {
                return $this->world->getProperty($name);
            }
            if (isset($this->world->sets[$name])) {
                return $this->world->sets[$name];
            }
            if (property_exists($this->world, $name)) {
                return $this->world->{$name};
            }
        }
        if ($this->owner instanceof DimxObject) {
            if ($this->owner->hasProperty($name)) {
                return $this->owner->getProperty($name);
            }
            if (property_exists($this->owner, $name)) {
                return $this->owner->{$name};
            }
        }
        return null;
    }

    public function hasVariable(string $name): bool
    {
        if (array_key_exists($name, $this->localVars) || strcasecmp($name, 'input') === 0) {
            return true;
        }
        if ($this->world !== null) {
            if ($this->world->hasProperty($name) || isset($this->world->sets[$name]) || property_exists($this->world, $name)) {
                return true;
            }
        }
        if ($this->owner instanceof DimxObject) {
            if ($this->owner->hasProperty($name) || property_exists($this->owner, $name)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Log a debug/diagnostic message to game engine log (debug.log) and World log.
     */
    public function log(mixed $message): void
    {
        if ($this->world !== null) {
            $this->world->log($message);
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->log($message);
        }
    }

    public function incIndent(): void
    {
        if ($this->world !== null) {
            $this->world->incIndent();
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->incIndent();
        }
    }

    public function decIndent(): void
    {
        if ($this->world !== null) {
            $this->world->decIndent();
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->decIndent();
        }
    }

    /**
     * Format an error message with the current script line number and source file name.
     */
    public function formatError(string $errMsg): string
    {
        return GameEngine::formatError($errMsg, $this->fileShort, $this->currLine);
    }

    /**
     * Log an error message to debug.log (and World log) with line number and source file name,
     * and treat it like a Display instruction to output the full error description (including
     * line number and source file name) to the appropriate console (e.g. $AGENT or $OWNER).
     */
    public function displayError(string $errMsg): void
    {
        $fullMsg = $this->formatError($errMsg);
        $this->log($fullMsg);

        $destination = ($this->agent instanceof DimxObject)
            ? $this->agent
            : (($this->owner instanceof DimxObject) ? $this->owner : $this->world);

        if ($destination instanceof DimxObject && method_exists($destination, 'display')) {
            $destination->display($fullMsg);
        } elseif ($destination instanceof Room) {
            foreach ($destination->getOccupants() as $occ) {
                if (method_exists($occ, 'display')) {
                    $occ->display($fullMsg);
                }
            }
        } elseif ($destination instanceof World) {
            $destination->broadcast($fullMsg);
        }
    }

    public function setArrayElement(string $name, int $index, mixed $val): void
    {
        if (array_key_exists($name, $this->localVars) && is_array($this->localVars[$name])) {
            $key = array_key_exists(0, $this->localVars[$name]) ? max(0, $index - 1) : $index;
            $this->localVars[$name][$key] = $val;
            return;
        }

        if ($this->world !== null) {
            $arr = $this->world->sets[$name] ?? $this->world->getProperty($name);
            if (!is_array($arr)) {
                $arr = [];
            }
            $key = array_key_exists(0, $arr) ? max(0, $index - 1) : $index;
            $arr[$key] = $val;
            $this->world->sets[$name] = $arr;
            $this->world->setProperty($name, $arr);
            return;
        }

        if (!isset($this->localVars[$name]) || !is_array($this->localVars[$name])) {
            $this->localVars[$name] = [];
        }
        $key = array_key_exists(0, $this->localVars[$name]) ? max(0, $index - 1) : $index;
        $this->localVars[$name][$key] = $val;
    }

    public function setSetElement(string $name, string $key, mixed $val): void
    {
        if (array_key_exists($name, $this->localVars)) {
            if (!is_array($this->localVars[$name])) {
                $this->localVars[$name] = [];
            }
            $targetKey = $key;
            foreach (array_keys($this->localVars[$name]) as $k) {
                if (strcasecmp((string)$k, $key) === 0) {
                    $targetKey = $k;
                    break;
                }
            }
            $this->localVars[$name][$targetKey] = $val;
            return;
        }

        if ($this->world !== null) {
            $arr = $this->world->sets[$name] ?? $this->world->getProperty($name);
            if (!is_array($arr)) {
                $arr = [];
            }
            $targetKey = $key;
            foreach (array_keys($arr) as $k) {
                if (strcasecmp((string)$k, $key) === 0) {
                    $targetKey = $k;
                    break;
                }
            }
            $arr[$targetKey] = $val;
            $this->world->sets[$name] = $arr;
            $this->world->setProperty($name, $arr);
            return;
        }

        if (!isset($this->localVars[$name]) || !is_array($this->localVars[$name])) {
            $this->localVars[$name] = [];
        }
        $this->localVars[$name][$key] = $val;
    }

    public function getArrayElement(string $name, int $index): mixed
    {
        $arr = $this->getVariable($name);
        if (is_array($arr)) {
            $vals = array_values($arr);
            if ($index >= 1 && $index <= count($vals)) {
                return $vals[$index - 1];
            }
            if (array_key_exists($index, $arr)) {
                return $arr[$index];
            }
            return null;
        }
        return null;
    }

    /**
     * Look up an element in a SmallBasic array/set by key or 1-based index.
     * Matches DimensioneX DimxParser: numeric indices perform 1-based positional lookup
     * (Dict.elementAt(n - 1)), while string indices perform key lookup (Dict.get(key))
     * with case-insensitive and positional fallback.
     */
    protected function lookupArrayValue(array $arr, mixed $evalKey): mixed
    {
        if (is_int($evalKey) || is_float($evalKey)) {
            $idx = (int)$evalKey;
            $vals = array_values($arr);
            if ($idx >= 1 && $idx <= count($vals)) {
                return $vals[$idx - 1];
            }
            if (array_key_exists($idx, $arr)) {
                return $arr[$idx];
            }
            return null;
        }

        $keyStr = (string)$evalKey;
        if ($keyStr !== '' && array_key_exists($keyStr, $arr)) {
            return $arr[$keyStr];
        }
        foreach ($arr as $k => $v) {
            if (strcasecmp((string)$k, $keyStr) === 0) {
                return $v;
            }
        }

        if ($keyStr !== '' && ctype_digit($keyStr)) {
            $idx = (int)$keyStr;
            foreach ($arr as $k => $v) {
                $ks = (string)$k;
                if ($ks !== '' && ctype_digit($ks) && (int)$ks === $idx) {
                    return $v;
                }
            }
            $vals = array_values($arr);
            if ($idx >= 1 && $idx <= count($vals)) {
                return $vals[$idx - 1];
            }
        }

        return null;
    }

    /**
     * Run a multi-line script string.
     */
    public function run(string $script): mixed
    {
        $this->hasReturned = false;
        $this->returnValue = $this->defaultResult;

        $prevFile = GameEngine::$currentScriptFile;
        $prevLine = GameEngine::$currentScriptLine;
        GameEngine::$currentScriptFile = $this->fileShort;
        GameEngine::$currentScriptLine = $this->currLine;

        if ($this->stackLevel > 0) {
            $this->incIndent();
        }
        if ($this->fileShort !== '' && $this->currLine > 0) {
            $this->log("{$this->fileShort}({$this->currLine}): running");
        }

        $isOuter = self::beginExecution();
        try {
            self::checkExecutionLimits($this->world, $this->fileShort, $this->currLine);
            $lines = $this->parseScriptToLines($script);
            return $this->executeLinesList($lines);
        } catch (ScriptTimeoutException $e) {
            if (!$isOuter) {
                throw $e;
            }
            $this->log("SCRIPT TIMEOUT: " . $e->getMessage());
            $this->displayError("ERROR: " . $e->getMessage());
            return false;
        } finally {
            self::endExecution($isOuter);
            if ($this->stackLevel > 0) {
                $this->decIndent();
            }
            GameEngine::$currentScriptFile = $prevFile;
            GameEngine::$currentScriptLine = $prevLine;
        }
    }

    /**
     * Run a pre-parsed list of line items (text + line number) within this runner instance.
     */
    public function runParsedLines(array $lines): mixed
    {
        $this->hasReturned = false;
        $this->returnValue = $this->defaultResult;

        $prevFile = GameEngine::$currentScriptFile;
        $prevLine = GameEngine::$currentScriptLine;
        GameEngine::$currentScriptFile = $this->fileShort;
        GameEngine::$currentScriptLine = $this->currLine;

        $this->incIndent();
        if ($this->fileShort !== '' && $this->currLine > 0) {
            $this->log("{$this->fileShort}({$this->currLine}): running");
        }

        $isOuter = self::beginExecution();
        try {
            self::checkExecutionLimits($this->world, $this->fileShort, $this->currLine);
            return $this->executeLinesList($lines);
        } catch (ScriptTimeoutException $e) {
            if (!$isOuter) {
                throw $e;
            }
            $this->log("SCRIPT TIMEOUT: " . $e->getMessage());
            $this->displayError("ERROR: " . $e->getMessage());
            return false;
        } finally {
            self::endExecution($isOuter);
            $this->decIndent();
            GameEngine::$currentScriptFile = $prevFile;
            GameEngine::$currentScriptLine = $prevLine;
        }
    }

    /**
     * Parse raw script into array of line items with accurate source line numbers.
     *
     * @return array<int, array{text: string, line: int}>
     */
    protected function parseScriptToLines(string $script): array
    {
        $rawLines = preg_split('/\r\n|\r|\n/', $script);
        $lines = [];
        $accum = '';
        $inQuote = false;
        $accumStartLine = 0;

        foreach ($rawLines as $rawIdx => $raw) {
            $rawLineNum = ($this->startLine > 0 ? $this->startLine : 1) + $rawIdx;

            if (!$inQuote) {
                $trimmed = trim($raw);
                if ($trimmed === '' || str_starts_with($trimmed, "'")) {
                    continue;
                }
                $accumStartLine = $rawLineNum;
            }

            $len = strlen($raw);
            $lineContent = '';
            for ($ci = 0; $ci < $len; $ci++) {
                $ch = $raw[$ci];
                if ($ch === '"') {
                    $inQuote = !$inQuote;
                    $lineContent .= $ch;
                } elseif ($ch === "'" && !$inQuote) {
                    break;
                } else {
                    $lineContent .= $ch;
                }
            }

            if ($accum === '') {
                $accum = $lineContent;
            } else {
                $accum .= "\n" . $lineContent;
            }

            if (!$inQuote) {
                $trimmedAccum = trim($accum);
                if ($trimmedAccum !== '') {
                    $lines[] = [
                        'text' => $trimmedAccum,
                        'line' => $accumStartLine,
                    ];
                }
                $accum = '';
            }
        }
        if ($accum !== '') {
            $trimmedAccum = trim($accum);
            if ($trimmedAccum !== '') {
                $lines[] = [
                    'text' => $trimmedAccum,
                    'line' => $accumStartLine,
                ];
            }
        }

        return $lines;
    }

    /**
     * Execute a sequence of pre-parsed line items.
     *
     * @param array<int, array{text: string, line: int}> $lines
     */
    protected function executeLinesList(array $lines): mixed
    {
        $count = count($lines);
        $i = 0;
        $result = $this->defaultResult;

        while ($i < $count && !$this->hasReturned) {
            self::checkExecutionLimits($this->world, $this->fileShort, $this->currLine);
            $lineItem = $lines[$i];
            $line = $lineItem['text'];
            $this->currLine = $lineItem['line'];
            GameEngine::$currentScriptFile = $this->fileShort;
            GameEngine::$currentScriptLine = $this->currLine;

            // Check for If block
            if (preg_match('/^IF\b\s*(.*)$/i', $line, $m)) {
                $condExpr = trim($m[1]);
                $condClean = preg_replace('/\s+THEN$/i', '', $condExpr);

                // Java: world.logger.debug("IF " + lookupElement(setTabSpace).strVal() + "...");
                $firstWord = '';
                if (preg_match('/^([^\s.]+)/', $condClean, $cm)) {
                    $firstWord = $cm[1];
                } else {
                    $firstWord = $condClean;
                }
                $this->log("IF {$firstWord}...");

                try {
                    $condVal = $this->evalCondition($condClean);
                } catch (ScriptTimeoutException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $this->displayError("ERROR: " . $e->getMessage());

                    // Skip the entire IF block to matching END_IF and proceed to the next instruction
                    $nesting = 1;
                    $i++;
                    while ($i < $count) {
                        $sub = $lines[$i]['text'];
                        if (preg_match('/^IF\b/i', $sub)) {
                            $nesting++;
                        } elseif (preg_match('/^(END_IF|END\s+IF|ENDIF)\b/i', $sub)) {
                            $nesting--;
                            if ($nesting === 0) {
                                $this->currLine = $lines[$i]['line'];
                                $i++;
                                break;
                            }
                        }
                        $i++;
                    }
                    continue;
                }

                // Java: world.logger.debug(expr.boolVal() ? "TRUE" : "FALSE");
                if ($condVal) {
                    $this->log("TRUE");
                } else {
                    $this->log("FALSE");
                }

                // Collect block up to End_If
                $thenLines = [];
                $elseLines = [];
                $inElse = false;
                $nesting = 1;
                $endIfLine = $this->currLine;
                $i++;

                while ($i < $count) {
                    $subItem = $lines[$i];
                    $sub = $subItem['text'];
                    $subLine = $subItem['line'];

                    if (preg_match('/^IF\b/i', $sub)) {
                        $nesting++;
                    } elseif (preg_match('/^(END_IF|END\s+IF|ENDIF)\b/i', $sub)) {
                        $nesting--;
                        if ($nesting === 0) {
                            $endIfLine = $subLine;
                            $i++;
                            break;
                        }
                    } elseif ($nesting === 1 && preg_match('/^ELSE\b/i', $sub)) {
                        $inElse = true;
                        $i++;
                        continue;
                    }

                    if ($inElse) {
                        $elseLines[] = $subItem;
                    } else {
                        $thenLines[] = $subItem;
                    }
                    $i++;
                }

                $execLines = $condVal ? $thenLines : $elseLines;
                if (!empty($execLines)) {
                    $blockStartLine = $execLines[0]['line'];
                    $subRunner = new ActionsRunner(
                        $this->world,
                        $this->owner,
                        $this->agent,
                        $this->target,
                        $this->input,
                        $this->defaultResult,
                        $this->fileShort,
                        $blockStartLine,
                        $this->fileName,
                        $this->stackLevel + 1
                    );
                    $subRunner->localVars =& $this->localVars;
                    $subRes = $subRunner->runParsedLines($execLines);
                    if ($subRunner->hasReturned) {
                        $this->hasReturned = true;
                        $this->returnValue = $subRunner->returnValue;
                        return $this->returnValue;
                    }
                    if ($subRes !== false && $subRes !== null && $subRes !== 0 && $subRes !== '0') {
                        $result = true;
                    }
                }

                // Java: if (world.logger.on) world.logger.debug(fileShort + "(" + currLine + "): " + actionverb.toUpperCase() + " executed");
                if ($this->fileShort !== '' && $endIfLine > 0) {
                    $this->log("{$this->fileShort}({$endIfLine}): IF executed");
                }
                $this->currLine = $endIfLine;
                continue;
            }

            // Check for For Each loop: For Each var In collection ... Next
            if (preg_match('/^FOR\s+EACH\b\s+([A-Za-z0-9_]+)\s+IN\s+(.+)$/i', $line, $fem)) {
                $varName = $fem[1];
                $collExpr = trim($fem[2]);
                try {
                    $collection = $this->evalValue($collExpr);
                } catch (ScriptTimeoutException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $this->displayError("ERROR: " . $e->getMessage());

                    // Skip the entire FOR block to matching NEXT and proceed to next instruction
                    $nesting = 1;
                    $i++;
                    while ($i < $count) {
                        $sub = $lines[$i]['text'];
                        if (preg_match('/^FOR\b/i', $sub)) {
                            $nesting++;
                        } elseif (preg_match('/^NEXT\b/i', $sub)) {
                            $nesting--;
                            if ($nesting === 0) {
                                $this->currLine = $lines[$i]['line'];
                                $i++;
                                break;
                            }
                        }
                        $i++;
                    }
                    continue;
                }
                if (!is_array($collection)) {
                    $collection = $this->getVariable($collExpr);
                }
                if (!is_array($collection)) {
                    $collection = [];
                }

                $loopLines = [];
                $nesting = 1;
                $nextEndLine = $this->currLine;
                $i++;

                while ($i < $count) {
                    $subItem = $lines[$i];
                    $sub = $subItem['text'];
                    $subLine = $subItem['line'];
                    if (preg_match('/^FOR\b/i', $sub)) {
                        $nesting++;
                    } elseif (preg_match('/^NEXT\b/i', $sub)) {
                        $nesting--;
                        if ($nesting === 0) {
                            $nextEndLine = $subLine;
                            $i++;
                            break;
                        }
                    }
                    $loopLines[] = $subItem;
                    $i++;
                }

                $elemIdx = 0;
                foreach ($collection as $item) {
                    self::checkExecutionLimits($this->world, $this->fileShort, $this->currLine);
                    $this->log("Looping. Set element # " . $elemIdx);
                    $this->setVariable($varName, $item);
                    $this->executeLinesList($loopLines);
                    if ($this->hasReturned) {
                        return $this->returnValue;
                    }
                    $elemIdx++;
                }
                if ($this->fileShort !== '' && $nextEndLine > 0) {
                    $this->log("{$this->fileShort}({$nextEndLine}): FOR executed");
                }
                $this->currLine = $nextEndLine;
                continue;
            }

            // Check for For loop: For var = start To end [Step s]
            if (preg_match('/^FOR\b\s+([A-Za-z0-9_]+)\s*=\s*(.+?)\s+TO\s+(.+?)(\s+STEP\s+(.+?))?$/i', $line, $fm)) {
                $varName = $fm[1];
                try {
                    $startVal = (int)$this->evalValue($fm[2]);
                    $endVal = (int)$this->evalValue($fm[3]);
                    $step = isset($fm[5]) ? (int)$this->evalValue($fm[5]) : 1;
                } catch (ScriptTimeoutException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $this->displayError("ERROR: " . $e->getMessage());

                    // Skip the entire FOR block to matching NEXT and proceed to next instruction
                    $nesting = 1;
                    $i++;
                    while ($i < $count) {
                        $sub = $lines[$i]['text'];
                        if (preg_match('/^FOR\b/i', $sub)) {
                            $nesting++;
                        } elseif (preg_match('/^NEXT\b/i', $sub)) {
                            $nesting--;
                            if ($nesting === 0) {
                                $this->currLine = $lines[$i]['line'];
                                $i++;
                                break;
                            }
                        }
                        $i++;
                    }
                    continue;
                }

                $loopLines = [];
                $nesting = 1;
                $nextEndLine = $this->currLine;
                $i++;

                while ($i < $count) {
                    $subItem = $lines[$i];
                    $sub = $subItem['text'];
                    $subLine = $subItem['line'];
                    if (preg_match('/^FOR\b/i', $sub)) {
                        $nesting++;
                    } elseif (preg_match('/^NEXT\b/i', $sub)) {
                        $nesting--;
                        if ($nesting === 0) {
                            $nextEndLine = $subLine;
                            $i++;
                            break;
                        }
                    }
                    $loopLines[] = $subItem;
                    $i++;
                }

                for ($val = $startVal; ($step > 0 ? $val <= $endVal : $val >= $endVal); $val += $step) {
                    self::checkExecutionLimits($this->world, $this->fileShort, $this->currLine);
                    $this->log("Looping. Index= " . $val);
                    $this->setVariable($varName, $val);
                    $this->executeLinesList($loopLines);
                    if ($this->hasReturned) {
                        return $this->returnValue;
                    }
                }
                if ($this->fileShort !== '' && $nextEndLine > 0) {
                    $this->log("{$this->fileShort}({$nextEndLine}): FOR executed");
                }
                $this->currLine = $nextEndLine;
                continue;
            }

            // Normal single statement execution
            try {
                $stmtRes = $this->executeStatement($line);
            } catch (ScriptTimeoutException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $this->displayError("ERROR: " . $e->getMessage());
                $i++;
                continue;
            }
            if ($this->hasReturned) {
                return $this->returnValue;
            }
            if ($stmtRes !== false && $stmtRes !== null && $stmtRes !== 0 && $stmtRes !== '0') {
                $result = true;
            }
            $i++;
        }

        return $this->hasReturned ? $this->returnValue : $result;
    }

    /**
     * Execute a single instruction statement.
     */
    protected function executeStatement(string $line): mixed
    {
        // Check for Return statement (e.g. "Return 0", "Return False", "Return $OWNER.Health > 0")
        if (preg_match('/^RETURN(\s+(.*))?$/i', $line, $m)) {
            $expr = trim($m[2] ?? '');
            $val = ($expr === '') ? true : $this->evalCondition($expr);
            $this->hasReturned = true;
            $this->returnValue = $val;
            return $val;
        }

        // 1. Property assignment e.g. "$WORLD.mode = 1", "box.open = 0", "$OWNER.image(\"N\").url = im.url"
        if (preg_match('/^(\$?[A-Za-z0-9_.]+(?:\([^\)]*\))?)\.([A-Za-z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
            $targetExpr = $m[1];
            $propName   = $m[2];
            $rawVal     = trim($m[3]);
            $val        = $this->evalValue($rawVal);

            $obj = $this->resolveObject($targetExpr);
            if ($obj === null) {
                $evalTarget = $this->evalValue($targetExpr);
                if ($evalTarget instanceof ManageableObject) {
                    $obj = $evalTarget;
                } elseif (is_string($evalTarget) && $evalTarget !== '') {
                    $obj = $this->world?->getObjectExt($evalTarget);
                }
            }
            if ($obj !== null) {
                if (strcasecmp($propName, 'image') === 0 && property_exists($obj, 'images')) {
                    if ($val instanceof Image) {
                        $obj->images['N'] = clone $val;
                    } elseif (is_string($val)) {
                        $imgSrc = $val;
                        if ($this->world !== null && !empty($this->world->imagesFolder) && !str_starts_with($imgSrc, 'http://') && !str_starts_with($imgSrc, 'https://') && !str_starts_with($imgSrc, '/')) {
                            $imgSrc = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($imgSrc, '/');
                        }
                        $imgW = $obj->images['N']->width ?? 350;
                        $imgH = $obj->images['N']->height ?? 235;
                        $obj->images['N'] = new Image($imgSrc, $imgW, $imgH);
                    }
                    if (property_exists($obj, 'image')) {
                        $obj->image = $obj->images['N'] ?? $val;
                    }
                } else {
                    $obj->setProperty($propName, $val);
                }
            }
            return true;
        }

        // 1c. Standalone object method call e.g. "victim.setProperty(cstLevel, 7)"
        if (preg_match('/^(\$?[A-Za-z0-9_.]+(?:\([^\)]*\))?)\.setProperty\s*\((.+)\)$/i', $line)) {
            $this->evalValue($line);
            return true;
        }

        // 1b. Property with key assignment e.g. "pathgate.image("E") = "pathgateeo.jpg"" or "garumir.accounts($AGENT.name) = 100"
        if (preg_match('/^(\$?[A-Za-z0-9_]+)\.([A-Za-z0-9_]+)\s*\(\s*(.+?)\s*\)\s*=\s*(.*)$/', $line, $m)) {
            $targetName = $m[1];
            $propName   = $m[2];
            $rawKey     = $this->evalValue($m[3]);
            $key        = is_string($rawKey) ? $rawKey : (string)$rawKey;
            $rawVal     = trim($m[4]);
            $val        = $this->evalValue($rawVal);

            $obj = $this->resolveObject($targetName);
            if ($obj !== null) {
                if ($propName === 'image' && property_exists($obj, 'images')) {
                    if ($val instanceof Image) {
                        $obj->images[$key] = $val;
                        $obj->image = $val;
                    } else {
                        $imgSrc = (string)$val;
                        if ($this->world !== null && !empty($this->world->imagesFolder) && !str_starts_with($imgSrc, 'http://') && !str_starts_with($imgSrc, 'https://') && !str_starts_with($imgSrc, '/')) {
                            $imgSrc = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($imgSrc, '/');
                        }
                        $imgW = $obj->images[$key]->width ?? 350;
                        $imgH = $obj->images[$key]->height ?? 235;
                        $obj->images[$key] = new Image($imgSrc, $imgW, $imgH);
                        $obj->image = $obj->images[$key];
                    }
                } else {
                    $prop = $obj->getProperty($propName) ?? [];
                    if (!is_array($prop)) $prop = [];
                    $prop[$key] = $val;
                    $obj->setProperty($propName, $prop);
                }
            }
            return true;
        }

        // 1c. Array/Set element assignment e.g. "score(i) = 0" or "s('key') = val"
        if (preg_match('/^([A-Za-z0-9_]+)\s*\(\s*(.+?)\s*\)\s*=\s*(.*)$/', $line, $m) && !str_contains($m[1], '.')) {
            $arrName = $m[1];
            $rawKey = $this->evalValue($m[2]);
            $val = $this->evalValue($m[3]);
            if (is_int($rawKey) || ctype_digit((string)$rawKey)) {
                $this->setArrayElement($arrName, (int)$rawKey, $val);
            } else {
                $strKey = is_string($rawKey) ? trim($rawKey, "\"'") : (string)$rawKey;
                $this->setSetElement($arrName, $strKey, $val);
            }
            return true;
        }

        // 1d. Local variable declarations: "Dim i", "Dim x = 0", "Dim a, b = 1, name"
        if (preg_match('/^DIM\s+(.+)$/is', $line, $dm)) {
            $decls = $this->parseArguments($dm[1]);
            foreach ($decls as $decl) {
                $decl = trim($decl);
                if ($decl === '') {
                    continue;
                }
                if (preg_match('/^([A-Za-z0-9_]+)\s*=\s*(.*)$/s', $decl, $m)) {
                    $this->setVariable($m[1], $this->evalValue($m[2]), true);
                } elseif (preg_match('/^([A-Za-z0-9_]+)$/', $decl, $m)) {
                    $this->localVars[$m[1]] = null;
                }
            }
            return true;
        }

        // 1e. Variable assignment without Dim e.g. "mode = 'pre'"
        if (preg_match('/^([A-Za-z0-9_]+)\s*=\s*(.*)$/s', $line, $m) && !str_contains($m[1], '.')) {
            $this->setVariable($m[1], $this->evalValue($m[2]), false);
            return true;
        }

        // Tokenize by verb and argument list
        $parts = preg_split('/\s+/', $line, 2);
        $verb = strtoupper($parts[0] ?? '');
        $argString = $parts[1] ?? '';

        // Also handle verb followed immediately by '(' e.g. "Debug("test")" or "Journal (title, ...)"
        if (preg_match('/^([A-Za-z0-9_]+)\s*\((.*)\)$/s', $line, $vm) && !str_contains($vm[1], '.')) {
            $verbCandidate = strtoupper($vm[1]);
            if (in_array($verbCandidate, ['DEBUG', 'DISPLAY', 'PRINT', 'PRINTRIGHT', 'SPEAK', 'BROADCAST', 'CALL', 'DROPITEMS', 'RESET', 'GOAL', 'JOURNAL', 'KILL', 'SETADD', 'SETREMOVE', 'ATTACHEVENT', 'SAVESETTING'], true)) {
                $verb = $verbCandidate;
                $argString = $vm[2];
            } elseif ($this->world?->getEvent($vm[1]) !== null) {
                return $this->actCall([], $line);
            }
        }

        if (str_starts_with($argString, '(') && str_ends_with($argString, ')') && strlen($argString) >= 2 && self::isFullyEnclosedInParens($argString)) {
            $argString = substr($argString, 1, -1);
        } elseif (str_starts_with($argString, '(') && in_array($verb, ['JOURNAL', 'DEBUG', 'DISPLAY', 'PRINT', 'PRINTRIGHT', 'SPEAK'], true) && $this->hasUnbalancedParens($argString)) {
            // Tolerate typo with leading '(' and missing closing ')' e.g. commons.dxl:4563 "Journal (person.name&...,..."
            $argString = ltrim(substr($argString, 1));
        }
        $args = $this->parseArguments($argString);

        return match ($verb) {
            'ATTACHEVENT'         => $this->actAttachEvent($args),
            'SAVESETTING'         => $this->actSaveSetting($args),
            'SETPANEL'   => $this->actSetPanel($args),
            'SPEAK'      => $this->actSpeak($args),
            'DISPLAY',
            'PRINT'      => $this->actDisplay($args),
            'PRINTRIGHT' => $this->actDisplay($args, true),
            'CALL'                => $this->actCall($args, $argString),
            'BROADCAST'           => $this->actBroadcast($args),
            'PLAYSOUND'           => $this->actPlaySound($args),
            'BROADCASTSOUND'      => $this->actBroadcastSound($args),
            'PLAYBACKGROUND'      => $this->actPlayBackground($args),
            'BROADCASTBACKGROUND' => $this->actBroadcastBackground($args),
            'MOVE'                => $this->actMove($args),
            'DROPITEMS'           => $this->actDropItems($args),
            'KILL'                => $this->actKill($args),
            'SETADD'              => $this->actSetAdd($args),
            'SETREMOVE'           => $this->actSetRemove($args),
            'GOAL'       => $this->actGoal($args),
            'JOURNAL'    => $this->actJournal($args),
            'RETURN'     => $this->actReturn($args, $argString),
            'OPEN'       => $this->actOpen($args),
            'CLOSE'      => $this->actClose($args),
            'SEARCH'     => $this->actSearch($args),
            'REFRESHVIEW'         => $this->actRefreshView($args),
            'SENDCMD'             => $this->actSendCmd($args),
            'NEWITEM'             => $this->actNewItem($args),
            'NEWCHARACTER'        => $this->actNewCharacter($args),
            'NEWLINK'             => $this->actNewLink($args),
            'RESET'      => $this->actReset($args),
            'GIVE'       => $this->actGive($args),
            'DEBUG'      => $this->actDebug($args),
            default      => ($this->world?->getEvent($parts[0] ?? '') !== null) ? $this->actCall([], $line) : true,
        };
    }

    /**
     * Reset [broadcastMsg] (SmallBasic 3.9.20)
     * Resets the game engine world state, re-seeding the world and re-synchronizing players.
     */
    protected function actReset(array $args = []): bool
    {
        if ($this->world !== null) {
            $this->world->reset = true;
            if (!empty($args)) {
                $rawMsg = (string)$args[0];
                $msg = self::formatValue($this->evalValue($rawMsg));
                if ((str_starts_with($msg, '"') && str_ends_with($msg, '"')) ||
                    (str_starts_with($msg, "'") && str_ends_with($msg, "'"))) {
                    $msg = substr($msg, 1, -1);
                }
                if ($msg !== '') {
                    $this->world->broadcast($msg);
                }
            }
            if ($this->world->engine !== null) {
                $this->world->engine->log("Action: RESET");
            } elseif (GameEngine::$activeInstance !== null) {
                GameEngine::$activeInstance->log("Action: RESET");
            }
        }
        return true;
    }

    /**
     * RefreshView [dest] (SmallBasic 3.9.21)
     * Forces an immediate client-side UI view refresh (dispatches "refresh!scene" to target).
     */
    protected function actRefreshView(array $args): bool
    {
        $dest = !empty($args) ? $this->resolveObject((string)$args[0]) : null;
        $target = $dest ?? ($this->agent instanceof DimxObject ? $this->agent : null) ?? $this->world;
        if ($target !== null && method_exists($target, 'sendCmd')) {
            return $target->sendCmd('refresh!scene');
        }
        return true;
    }

    /**
     * SendCmd [dest,] command (SmallBasic 3.9.24)
     * Dispatches a client command to the player's client interface.
     */
    protected function actSendCmd(array $args): bool
    {
        if (empty($args)) {
            return false;
        }
        if (count($args) === 1) {
            $target = ($this->agent instanceof DimxObject ? $this->agent : null) ?? $this->world;
            $cmd = self::formatValue($this->evalValue((string)$args[0]));
        } else {
            $dest = $this->resolveObject((string)$args[0]);
            $target = $dest ?? ($this->agent instanceof DimxObject ? $this->agent : null) ?? $this->world;
            $cmd = self::formatValue($this->evalValue((string)$args[1]));
        }
        $cmd = trim($cmd, "\"' \t");
        if ($target !== null && method_exists($target, 'sendCmd')) {
            return $target->sendCmd($cmd);
        }
        return true;
    }

    /**
     * Debug instruction (SmallBasic 3.9.5):
     * Sends a debug message to the engine log (debug.log in the system folder).
     */
    protected function actDebug(array $args): bool
    {
        if (empty($args)) {
            $message = '';
        } else {
            $parts = [];
            foreach ($args as $arg) {
                $evalRes = $this->evalValue((string)$arg);
                if ($evalRes instanceof Image) {
                    $val = $evalRes->toHtml();
                } else {
                    $val = self::formatValue($evalRes);
                    if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                        (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                        $val = substr($val, 1, -1);
                    }
                }
                $parts[] = $val;
            }
            $message = implode(' ', $parts);
        }

        $this->log($message);

        return true;
    }

    /**
     * NewItem instruction (SmallBasic 3.10.39):
     * Dynamically creates a new item inside container.
     */
    protected function actNewItem(array $args): bool
    {
        $this->createNewItem(
            $args[0] ?? '',
            $args[1] ?? '',
            $args[2] ?? '',
            $args[3] ?? '',
            $args[4] ?? ''
        );
        return true;
    }

    /**
     * NewCharacter instruction (SmallBasic 3.10.35):
     * Dynamically creates a new character inside room/container.
     */
    protected function actNewCharacter(array $args): bool
    {
        $this->createNewCharacter(
            $args[0] ?? '',
            $args[1] ?? '',
            $args[2] ?? '',
            $args[3] ?? '',
            $args[4] ?? ''
        );
        return true;
    }

    /**
     * NewLink instruction (SmallBasic 3.10.37):
     * Dynamically creates a navigational link between two rooms.
     */
    protected function actNewLink(array $args): bool
    {
        $this->createNewLink(
            $args[0] ?? '',
            $args[1] ?? '',
            $args[2] ?? '',
            $args[3] ?? '',
            $args[4] ?? '',
            $args[5] ?? '',
            $args[6] ?? '',
            $args[7] ?? ''
        );
        return true;
    }

    /**
     * Create a new dynamic item in a container.
     * NewItem( container, name, descr, image, attributes ) (SmallBasic 3.10.39)
     */
    public function createNewItem(
        mixed $rawContainer,
        mixed $rawName,
        mixed $rawDescr,
        mixed $rawImage,
        mixed $rawAttrs
    ): ?string {
        $evalContainer = is_string($rawContainer) ? $this->evalValue($rawContainer) : $rawContainer;
        $opos = null;
        if ($evalContainer instanceof AdvObject) {
            $opos = $evalContainer;
        } elseif (is_string($evalContainer) && $evalContainer !== '') {
            $opos = $this->resolveObject($evalContainer) ?? $this->world?->getObjectExt($evalContainer);
        }

        $evalName = is_string($rawName) ? $this->evalValue($rawName) : $rawName;
        $name = is_string($evalName) ? trim($evalName, "\"'") : (string)$evalName;

        $evalDescr = ($rawDescr === null || strcasecmp(trim((string)$rawDescr), 'null') === 0)
            ? ''
            : (is_string($rawDescr) ? $this->evalValue($rawDescr) : $rawDescr);
        $descr = ($evalDescr !== null && strcasecmp((string)$evalDescr, 'null') !== 0) ? (is_string($evalDescr) ? trim($evalDescr, "\"'") : (string)$evalDescr) : '';

        $evalImg = ($rawImage === null || strcasecmp(trim((string)$rawImage), 'null') === 0)
            ? null
            : (is_string($rawImage) ? $this->evalValue($rawImage) : $rawImage);
        $image = null;
        if ($evalImg instanceof Image) {
            $image = $evalImg;
        } elseif (is_string($evalImg) && $evalImg !== '' && strcasecmp($evalImg, 'null') !== 0) {
            $imgSrc = trim($evalImg, "\"'");
            if ($this->world !== null && !empty($this->world->imagesFolder)
                && !str_starts_with($imgSrc, 'http://') && !str_starts_with($imgSrc, 'https://') && !str_starts_with($imgSrc, '/')) {
                $imgSrc = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($imgSrc, '/');
            }
            $image = new Image($imgSrc, 0, 0);
        }

        $evalAttrs = ($rawAttrs === null || strcasecmp(trim((string)$rawAttrs), 'null') === 0)
            ? ''
            : (is_string($rawAttrs) ? $this->evalValue($rawAttrs) : $rawAttrs);
        if (is_string($evalAttrs)) {
            $evalAttrs = trim($evalAttrs, "\"'");
        }

        $posId = $opos?->id ?? (is_string($evalContainer) ? $evalContainer : '');
        $id = $this->world?->getNextId() ?? ('_obj' . uniqid());

        $item = new Item($this->world, $name, $id, $descr, null, $evalAttrs, 5, 1, $posId);
        if ($image !== null) {
            $item->setImage('N', $image);
        }

        if ($this->world !== null) {
            $this->world->addItem($item);
        }

        if ($opos !== null) {
            while ($opos->container !== null && $opos->getFreeSpace() < $item->volume) {
                $opos = $opos->container;
            }
            $opos->addObject($item);
        }

        return $item->id;
    }

    /**
     * Create a new dynamic NPC character in a room.
     * NewCharacter( room, name, descr, image, attributes ) (SmallBasic 3.10.35)
     */
    public function createNewCharacter(
        mixed $rawRoom,
        mixed $rawName,
        mixed $rawDescr,
        mixed $rawImage,
        mixed $rawAttrs
    ): ?string {
        $evalRoom = is_string($rawRoom) ? $this->evalValue($rawRoom) : $rawRoom;
        $opos = null;
        if ($evalRoom instanceof AdvObject) {
            $opos = $evalRoom;
        } elseif (is_string($evalRoom) && $evalRoom !== '') {
            $opos = $this->resolveObject($evalRoom) ?? $this->world?->getRoom($evalRoom) ?? $this->world?->getObjectExt($evalRoom);
        }

        $evalName = is_string($rawName) ? $this->evalValue($rawName) : $rawName;
        $name = is_string($evalName) ? trim($evalName, "\"'") : (string)$evalName;

        $evalDescr = ($rawDescr === null || strcasecmp(trim((string)$rawDescr), 'null') === 0)
            ? ''
            : (is_string($rawDescr) ? $this->evalValue($rawDescr) : $rawDescr);
        $descr = ($evalDescr !== null && strcasecmp((string)$evalDescr, 'null') !== 0)
            ? (is_string($evalDescr) ? trim($evalDescr, "\"'") : (string)$evalDescr)
            : '';

        $evalImg = ($rawImage === null || strcasecmp(trim((string)$rawImage), 'null') === 0)
            ? null
            : (is_string($rawImage) ? $this->evalValue($rawImage) : $rawImage);
        $image = null;
        if ($evalImg instanceof Image) {
            $image = $evalImg;
        } elseif (is_string($evalImg) && $evalImg !== '' && strcasecmp($evalImg, 'null') !== 0) {
            $imgSrc = trim($evalImg, "\"'");
            if ($this->world !== null && !empty($this->world->imagesFolder)
                && !str_starts_with($imgSrc, 'http://') && !str_starts_with($imgSrc, 'https://') && !str_starts_with($imgSrc, '/')) {
                $imgSrc = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($imgSrc, '/');
            }
            $image = new Image($imgSrc, 0, 0);
        }

        $evalAttrs = ($rawAttrs === null || strcasecmp(trim((string)$rawAttrs), 'null') === 0)
            ? ''
            : (is_string($rawAttrs) ? $this->evalValue($rawAttrs) : $rawAttrs);
        if (is_string($evalAttrs)) {
            $evalAttrs = trim($evalAttrs, "\"'");
        }

        $posId = $opos?->id ?? (is_string($evalRoom) ? $evalRoom : '');
        $id = $this->world?->getNextId() ?? ('_char' . uniqid());

        $defaultAttrList = $this->world?->charactersDefaultAttrlist ?? '';
        $attrList = $defaultAttrList;
        if (is_string($evalAttrs) && $evalAttrs !== '') {
            $attrList = ($attrList !== '') ? ($attrList . ',' . $evalAttrs) : $evalAttrs;
        }

        $capacity = $this->world?->defaultCharacter?->capacity ?? 5;
        $volume = 10;
        $char = new Character($this->world, $name, $id, $descr, null, $attrList, $capacity, $volume, $posId);
        if (is_array($evalAttrs) && !empty($evalAttrs)) {
            $char->setAttrList($evalAttrs);
        }
        if ($image !== null) {
            $char->setImage('N', $image);
        }

        if ($this->world !== null) {
            $this->world->addCharacter($char);
        }

        if ($opos instanceof AdvObject) {
            $char->move($opos, false);
            $opos->sendCmd('refresh!scene');
        }

        return $char->id;
    }

    /**
     * Create a new dynamic navigational link between rooms.
     * NewLink( from, to, orientation, bidirectional, name, description, image, attributes ) (SmallBasic 3.10.37)
     */
    public function createNewLink(
        mixed $rawFrom,
        mixed $rawTo,
        mixed $rawDir,
        mixed $rawBidi,
        mixed $rawName,
        mixed $rawDescr,
        mixed $rawImage,
        mixed $rawAttrs
    ): ?string {
        $evalFrom = is_string($rawFrom) ? $this->evalValue($rawFrom) : $rawFrom;
        $fromRoom = null;
        if ($evalFrom instanceof Room) {
            $fromRoom = $evalFrom;
        } elseif ($evalFrom instanceof AdvObject) {
            $fromRoom = $evalFrom->getRoom() ?? $evalFrom;
        } elseif (is_string($evalFrom) && $evalFrom !== '') {
            $obj = $this->resolveObject($evalFrom) ?? $this->world?->getRoom($evalFrom) ?? $this->world?->getObjectExt($evalFrom);
            if ($obj instanceof Room) {
                $fromRoom = $obj;
            } elseif ($obj instanceof AdvObject) {
                $fromRoom = $obj->getRoom() ?? $obj;
            }
        }

        $evalTo = is_string($rawTo) ? $this->evalValue($rawTo) : $rawTo;
        $toRoom = null;
        if ($evalTo instanceof Room) {
            $toRoom = $evalTo;
        } elseif ($evalTo instanceof AdvObject) {
            $toRoom = $evalTo->getRoom() ?? $evalTo;
        } elseif (is_string($evalTo) && $evalTo !== '') {
            $obj = $this->resolveObject($evalTo) ?? $this->world?->getRoom($evalTo) ?? $this->world?->getObjectExt($evalTo);
            if ($obj instanceof Room) {
                $toRoom = $obj;
            } elseif ($obj instanceof AdvObject) {
                $toRoom = $obj->getRoom() ?? $obj;
            }
        }

        $evalDir = is_string($rawDir) ? $this->evalValue($rawDir) : $rawDir;
        $direction = is_string($evalDir) ? strtoupper(trim($evalDir, "\"' \t")) : 'N';
        if ($direction === '') {
            $direction = 'N';
        }

        $evalBidi = is_string($rawBidi) ? $this->evalValue($rawBidi) : $rawBidi;
        if (is_bool($evalBidi)) {
            $bidirectional = $evalBidi;
        } elseif (is_numeric($evalBidi)) {
            $bidirectional = ((int)$evalBidi !== 0);
        } else {
            $bStr = strtolower(trim((string)$evalBidi, "\"' \t"));
            $bidirectional = ($bStr === 'true' || $bStr === '1' || $bStr === 'yes');
        }

        $evalName = ($rawName === null || strcasecmp(trim((string)$rawName), 'null') === 0)
            ? ''
            : (is_string($rawName) ? $this->evalValue($rawName) : $rawName);
        $name = is_string($evalName) ? trim($evalName, "\"'") : (string)$evalName;
        if ($name === '*') {
            $name = '';
        }

        $evalDescr = ($rawDescr === null || strcasecmp(trim((string)$rawDescr), 'null') === 0)
            ? ''
            : (is_string($rawDescr) ? $this->evalValue($rawDescr) : $rawDescr);
        $descr = ($evalDescr !== null && strcasecmp((string)$evalDescr, 'null') !== 0)
            ? (is_string($evalDescr) ? trim($evalDescr, "\"'") : (string)$evalDescr)
            : '';

        $evalImg = ($rawImage === null || strcasecmp(trim((string)$rawImage), 'null') === 0)
            ? null
            : (is_string($rawImage) ? $this->evalValue($rawImage) : $rawImage);
        $image = null;
        if ($evalImg instanceof Image) {
            $image = $evalImg;
        } elseif (is_string($evalImg) && $evalImg !== '' && strcasecmp($evalImg, 'null') !== 0) {
            $imgSrc = trim($evalImg, "\"'");
            if ($this->world !== null && !empty($this->world->imagesFolder)
                && !str_starts_with($imgSrc, 'http://') && !str_starts_with($imgSrc, 'https://') && !str_starts_with($imgSrc, '/')) {
                $imgSrc = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($imgSrc, '/');
            }
            $image = new Image($imgSrc, 0, 0);
        }

        $evalAttrs = ($rawAttrs === null || strcasecmp(trim((string)$rawAttrs), 'null') === 0)
            ? ''
            : (is_string($rawAttrs) ? $this->evalValue($rawAttrs) : $rawAttrs);
        if (is_string($evalAttrs)) {
            $evalAttrs = trim($evalAttrs, "\"'");
        }

        $id = $this->world?->getNextId() ?? ('_link' . uniqid());

        $link = new Link(
            $this->world,
            $name,
            $id,
            $fromRoom,
            $toRoom,
            $bidirectional,
            $direction,
            $descr,
            null,
            $evalAttrs
        );
        if ($image !== null) {
            $link->setImage('N', $image);
        }

        if ($this->world !== null) {
            $this->world->addLink($link);
        }

        if ($fromRoom instanceof AdvObject) {
            $fromRoom->sendCmd('refresh!scene');
        }
        if ($toRoom instanceof AdvObject) {
            $toRoom->sendCmd('refresh!scene');
        }

        return $link->id;
    }

    /**
     * NewRoom( name ) function implementation (DimensioneY).
     * Creates a new Room with a system-generated ID and the specified name,
     * registers it in the World, and returns the newly created room's ID.
     */
    protected function createNewRoom(mixed $rawName): string
    {
        $evalName = ($rawName === null || strcasecmp(trim((string)$rawName), 'null') === 0)
            ? ''
            : (is_string($rawName) ? $this->evalValue($rawName) : $rawName);
        $name = is_string($evalName) ? trim($evalName, "\"'") : (string)self::formatValue($evalName);

        $id = $this->world?->getNextId() ?? ('_room' . uniqid());
        $room = new Room($this->world, $name, $id, '', null, '');

        if ($this->world !== null) {
            $this->world->addRoom($room);
        }

        return $room->id;
    }

    public function actOpen(array $args): bool
    {
        if (empty($args)) {
            return false;
        }
        $targetName = $args[0];
        $obj = $this->resolveObject($targetName);
        if ($obj instanceof AdvObject) {
            $agent = ($this->agent instanceof Character) ? $this->agent : null;
            if ($agent !== null) {
                return $agent->actOpen($obj);
            }
            return $obj->open(null);
        }
        return false;
    }

    public function actClose(array $args): bool
    {
        if (empty($args)) {
            return false;
        }
        $targetName = $args[0];
        $obj = $this->resolveObject($targetName);
        if ($obj instanceof AdvObject) {
            $agent = ($this->agent instanceof Character) ? $this->agent : null;
            if ($agent !== null) {
                return $agent->actClose($obj);
            }
            return $obj->close(null);
        }
        return false;
    }

    public function actSearch(array $args): bool
    {
        $targetObj = null;
        if (!empty($args)) {
            $targetName = $args[0];
            $targetObj = $this->resolveObject($targetName);
        }
        $agent = ($this->agent instanceof Character) ? $this->agent : null;
        if ($agent !== null) {
            return $agent->actSearch($targetObj);
        }
        return false;
    }

    public function actGive(array $args): bool
    {
        if (count($args) < 2) {
            return false;
        }
        $itemObj = $this->resolveObject((string)$args[0]);
        $recipObj = $this->resolveObject((string)$args[1]);
        if ($itemObj instanceof AdvObject && $recipObj instanceof Character) {
            $agent = ($this->agent instanceof Character) ? $this->agent : null;
            if ($agent !== null) {
                return $agent->actGive($itemObj, $recipObj);
            }
        }
        return false;
    }

    protected function actReturn(array $args, string $argString = ''): mixed
    {
        $raw = trim($argString) !== '' ? trim($argString) : implode(' ', $args);
        $val = ($raw !== '') ? $this->evalCondition($raw) : true;
        $this->hasReturned = true;
        $this->returnValue = $val;
        return $val;
    }

    /**
     * SetPanel [destination,] panelId
     */
    protected function actSetPanel(array $args): bool
    {
        if (count($args) === 1) {
            $target = $this->world;
            $panelId = (string)$args[0];
        } else {
            $targetObj = $this->resolveObject((string)($args[0] ?? ''));
            $target = $targetObj ?? $this->world;
            $panelId = (string)($args[1] ?? '');
        }

        $panelId = trim($panelId, "\"' \t");
        if ($target instanceof World || $target instanceof PeopleContainer || $target instanceof Player) {
            return $target->setPanel($panelId);
        }
        return false;
    }

    /**
     * Speak [speaker,] [destination,] msg1 [, msg2, ...]
     * As per DimensioneX ActionsRunner semantics & Developer's Reference §3.9.29:
     * - If destination is omitted, default destination is $AGENT.
     * - If speaker is omitted, default speaker is $OWNER.
     * - Only a Character (NPC or Player) can speak. If the speaker is not a Character
     *   (e.g. an Item, Room, or null), the speaker defaults to the world's default
     *   character ("a voice...", id "SYS").
     * - Phrases cycle sequentially across multiple calls for the recipient, wrapping around.
     * - A phrase "*" signals onSpeechFinish without outputting text to chat.
     */
    protected function actSpeak(array $args): bool
    {
        if (empty($args)) {
            return false;
        }

        $isLiteral = function(mixed $s): bool {
            if (!is_string($s)) {
                return true;
            }
            $t = trim($s);
            if ($t === '') {
                return true;
            }
            return str_starts_with($t, '"') || str_starts_with($t, "'") || is_numeric($t);
        };

        $p0 = $args[0] ?? null;
        $p0Obj = (!$isLiteral($p0)) ? $this->resolveObjectArg($p0, true) : null;

        if ($p0Obj === null) {
            // Compact syntax: Speak msg1 [, msg2, ...]
            // Default speaker is $OWNER, default destination is $AGENT
            $speakerObj = $this->owner;
            $destination = ($this->agent instanceof DimxObject) ? $this->agent : $this->world;
            $messages = $args;
        } else {
            // p0 is an object ID/reference. Check p1:
            $p1 = $args[1] ?? null;
            $p1Obj = ($p1 !== null && !$isLiteral($p1)) ? $this->resolveObjectArg($p1, true) : null;

            if ($p1Obj === null) {
                // DimensioneX ActionsRunner.java:
                // "p0 is an id - assume it is dest"
                // "from is missing - insert default speaker"
                $speakerObj = $this->owner;
                $destination = $p0Obj;
                $messages = array_slice($args, 1);
            } else {
                // Explicit speaker and destination: Speak speaker, destination, msg1 [, msg2, ...]
                $speakerObj = $p0Obj;
                $destination = $p1Obj;
                $messages = array_slice($args, 2);
            }
        }

        if (empty($messages)) {
            return false;
        }

        // Validate speaker: only a Character (or Player) can speak!
        // Inanimate objects (Item, Room, etc.) cannot speak; fallback to world default character ("a voice...")
        if (!($speakerObj instanceof Character)) {
            $speakerId = ($speakerObj instanceof DimxObject) ? $speakerObj->id : (($p0 !== null) ? (string)$p0 : 'null');
            $this->log("Warning: invalid speaker: {$speakerId}");
            $speakerObj = $this->world->getDefaultCharacter();
        }
        $speaker = ($speakerObj instanceof ManageableObject && !empty($speakerObj->name))
            ? $speakerObj->name
            : I18n::t('a voice');

        if ($destination === null) {
            $this->log("WARNING: NULL destination");
            return true;
        }

        // Sequential message selection across dialogue interactions (stored on destination target)
        $nextIdx = 0;
        if (count($messages) > 1) {
            $msgKey = '__act_speak_' . md5(implode('||', $messages));
            $lastIdx = ($destination instanceof DimxObject) ? $destination->getProperty($msgKey) : null;
            $nextIdx = ($lastIdx !== null && is_numeric($lastIdx)) ? ((int)$lastIdx + 1) : 0;
            if ($nextIdx >= count($messages)) {
                $nextIdx = 0;
            }
            if ($destination instanceof DimxObject) {
                $destination->setProperty($msgKey, $nextIdx);
            }
        }

        $paramIdx = 2 + $nextIdx;
        if (!isset($messages[$nextIdx])) {
            $this->log("actSpeak: par{$paramIdx} is a null message - won't speak");
            return true;
        }

        $evalRes = $this->evalValue((string)$messages[$nextIdx]);
        if ($evalRes instanceof Image) {
            $chosen = $evalRes->toHtml();
        } else {
            $chosen = self::formatValue($evalRes);
            $chosen = trim($chosen, "\"'");
        }

        $destStr = ($destination instanceof DimxObject) ? (string)$destination : (($this->agent instanceof Character) ? (string)$this->agent : 'world');
        $this->log("Speaking parameter #{$paramIdx} to {$destStr}: {$chosen}");

        // Special marker "*": signals speech finished
        if ($chosen === '*') {
            $destId = ($destination instanceof DimxObject) ? $destination->id : '';
            $this->world->fireEvent('onSpeechFinish', $speakerObj, $destination, $destId);
            return true;
        }

        // Determine recipient name / room:
        $recipientName = null;
        $roomId = null;
        if ($destination instanceof Player) {
            $recipientName = $destination->name;
        } elseif ($destination instanceof Character) {
            $recipientName = $destination->name;
        } elseif ($destination instanceof Room) {
            $roomId = $destination->id;
            $recipientName = null;
        } elseif ($destination === null && $this->agent instanceof Player) {
            $recipientName = $this->agent->name;
        }

        // If destination is explicitly World, broadcast to all
        if ($destination instanceof World) {
            $recipientName = null;
            $roomId = null;
        }

        // Spoken messages are inserted into the chat messages queue for the target
        $this->world->postChatMessage($speaker, $chosen, $recipientName, $roomId);

        // Fire onHear on destination if applicable (avoid cascading onHear)
        static $speaking = false;
        if (!$speaking) {
            $speaking = true;
            try {
                if ($destination instanceof ManageableObject && $destination !== $speakerObj) {
                    $this->world->fireEvent('onHear', $destination, $speakerObj, $chosen);
                } elseif ($destination instanceof Room) {
                    foreach ($destination->getOccupants() as $occ) {
                        if ($occ !== $speakerObj) {
                            $this->world->fireEvent('onHear', $occ, $speakerObj, $chosen);
                        }
                    }
                }
            } finally {
                $speaking = false;
            }
        }

        return true;
    }

    /**
     * Display / Print [destination,] msg1 [, msg2, ...]
     * Outputs formatted messages directly to player console(s).
     *
     * As per DimensioneX ActionsRunner.java & SmallBasic Developer's Reference §3.9.6 / §3.9.18:
     * - If destination is omitted, default destination is $AGENT (or $OWNER if agent is null).
     * - If destination is $WORLD, displays to all players connected to the world.
     * - If destination is a Room, displays to all players/characters in that room.
     * - If destination is a Player/Character, displays directly to that player's console via display().
     * - When multiple messages are specified, they cycle sequentially across interactions.
     */
    protected function actDisplay(array $args, bool $rightColumn = false): bool
    {
        if (empty($args)) {
            return false;
        }

        $isLiteral = function(mixed $s): bool {
            if (!is_string($s)) {
                return true;
            }
            $t = trim($s);
            if ($t === '') {
                return true;
            }
            return str_starts_with($t, '"') || str_starts_with($t, "'") || is_numeric($t);
        };

        $p0 = $args[0] ?? null;
        $p0Obj = (!$isLiteral($p0)) ? $this->resolveObjectArg($p0) : null;

        if ($p0Obj === null || count($args) === 1) {
            // Compact syntax: Display msg1 [, msg2, ...]
            // Default destination is $AGENT (fallback to $OWNER or $WORLD)
            $destination = ($this->agent instanceof DimxObject)
                ? $this->agent
                : (($this->owner instanceof DimxObject) ? $this->owner : $this->world);
            $messages = $args;
        } else {
            // Explicit destination: Display destination, msg1 [, msg2, ...]
            $destination = $p0Obj;
            $messages = array_slice($args, 1);
        }

        if (empty($messages)) {
            return false;
        }

        // Sequential message selection across interactions
        $nextIdx = 0;
        if (count($messages) > 1) {
            $msgKey = '__act_disp_' . md5(implode('||', $messages));
            $lastIdx = ($destination instanceof DimxObject) ? $destination->getProperty($msgKey) : null;
            $nextIdx = ($lastIdx !== null && is_numeric($lastIdx)) ? ((int)$lastIdx + 1) : 0;
            if ($nextIdx >= count($messages)) {
                $nextIdx = 0;
            }
            if ($destination instanceof DimxObject) {
                $destination->setProperty($msgKey, $nextIdx);
            }
        }

        $evalRes = $this->evalValue((string)$messages[$nextIdx]);
        if ($evalRes instanceof Image) {
            $chosen = $evalRes->toHtml();
        } else {
            $chosen = self::formatValue($evalRes);
            if ((str_starts_with($chosen, '"') && str_ends_with($chosen, '"')) ||
                (str_starts_with($chosen, "'") && str_ends_with($chosen, "'"))) {
                $chosen = substr($chosen, 1, -1);
            }
        }
		
        $destId = ($destination instanceof DimxObject) ? $destination->id : (($this->agent instanceof Character) ? $this->agent->id : 'unknown');
        $this->log("Displaying to {$destId}: {$chosen}");

        // Display to destination
        if ($destination instanceof DimxObject) {
            if ($rightColumn && method_exists($destination, 'displayRight')) {
                $destination->displayRight($chosen);
            } else {
                $destination->display($chosen);
            }
        } elseif ($this->agent instanceof Character) {
            $this->agent->display($chosen);
        }

        return true;
    }

    /**
     * Call subroutine, event, or object.event
     * Syntax:
     *   Call object.event
     *   Call subroutineName
     *   Call subroutineName(arg1, arg2, ...)
     */
    protected function actCall(array $args, string $argString = ''): mixed
    {
        $raw = trim($argString);
        if ($raw === '') {
            $raw = implode(' ', $args);
        }
        if ($raw === '') {
            return true;
        }

        $subName = $raw;
        $callArgs = [];
        if (preg_match('/^([A-Za-z0-9_.]+)\s*(?:\((.*)\))?$/', $raw, $m)) {
            $subName = trim($m[1]);
            if (isset($m[2]) && trim($m[2]) !== '') {
                $rawArgs = $this->parseArguments($m[2]);
                foreach ($rawArgs as $a) {
                    $callArgs[] = $this->evalValue($a);
                }
            }
        }

        // 1. If subName has a dot, e.g. "gate1.onOpen"
        if (str_contains($subName, '.')) {
            [$objId, $evtName] = explode('.', $subName, 2);
            $obj = $this->resolveObject($objId);
            return $this->world->fireEvent($evtName, $obj, $this->agent, $this->target, $callArgs, true);
        }

        // 2. Direct event / subroutine in world (bypass owner.event qualification to avoid self-recursion)
        $ev = $this->world?->getEvent($subName);
        if ($ev !== null) {
            return $ev->fire($this->owner, $this->agent, $this->target, $callArgs, true, $this->world);
        }
        return true;
    }

    /**
     * Broadcast message to all connected players in the world.
     */
    protected function actBroadcast(array $args): bool
    {
        $rawMsg = $args[0] ?? '';
        $msg = self::formatValue($this->evalValue((string)$rawMsg));
        return $this->world->broadcast($msg);
    }

    /**
     * PlaySound [destination,] soundFile
     * Plays a one-shot sound FX to a player, a room/PeopleContainer, or $WORLD.
     *
     * - If destination is omitted, default destination is $AGENT (or $OWNER / $WORLD fallback).
     * - If destination is a Player, that player receives the sound.
     * - If destination is a Room / PeopleContainer, all players in that container receive the sound.
     * - If destination is $WORLD, all players in the world receive the sound.
     */
    protected function actPlaySound(array $args): bool
    {
        if (empty($args)) {
            return false;
        }

        if (count($args) === 1) {
            $destination = ($this->agent instanceof DimxObject)
                ? $this->agent
                : (($this->owner instanceof DimxObject) ? $this->owner : $this->world);
            $rawSound = (string)$args[0];
        } else {
            $p0 = trim((string)$args[0]);
            $destObj = $this->resolveObject($p0);
            if ($destObj === null) {
                $evalDest = $this->evalValue($p0);
                if ($evalDest instanceof DimxObject) {
                    $destObj = $evalDest;
                } elseif (is_string($evalDest) && $evalDest !== '') {
                    $destObj = $this->world->getObjectExt($evalDest);
                }
            }
            if ($destObj !== null) {
                $destination = $destObj;
                $rawSound = (string)$args[1];
            } else {
                $destination = ($this->agent instanceof DimxObject)
                    ? $this->agent
                    : (($this->owner instanceof DimxObject) ? $this->owner : $this->world);
                $rawSound = (string)$args[0];
            }
        }

        $evalSound = $this->evalValue($rawSound);
        $soundFile = ($evalSound !== null && $evalSound !== false) ? (string)$evalSound : '';
        if ((str_starts_with($soundFile, '"') && str_ends_with($soundFile, '"')) ||
            (str_starts_with($soundFile, "'") && str_ends_with($soundFile, "'"))) {
            $soundFile = substr($soundFile, 1, -1);
        }
        $soundFile = trim($soundFile);
        if ($soundFile === '') {
            return false;
        }

        if ($destination instanceof DimxObject) {
            return $destination->playSound($soundFile);
        }

        return false;
    }

    /**
     * BroadcastSound soundFile
     * Plays a one-shot sound FX to all connected players in the world.
     */
    protected function actBroadcastSound(array $args): bool
    {
        if (empty($args)) {
            return false;
        }
        $rawSound  = (string)$args[0];
        $evalSound = $this->evalValue($rawSound);
        $soundFile = ($evalSound !== null && $evalSound !== false) ? (string)$evalSound : '';
        if ((str_starts_with($soundFile, '"') && str_ends_with($soundFile, '"')) ||
            (str_starts_with($soundFile, "'") && str_ends_with($soundFile, "'"))) {
            $soundFile = substr($soundFile, 1, -1);
        }
        $soundFile = trim($soundFile);
        if ($soundFile === '') {
            return false;
        }
        return $this->world->playSound($soundFile);
    }

    /**
     * PlayBackground [destination,] soundFile [, loop]
     * Plays background music on the target destination:
     * - If destination is a Player (or omitted when $AGENT is present), plays for that player only
     *   (leaving the room and other players in that room untouched).
     * - If destination is a Room / PeopleContainer, sets backgroundMusic on that container and plays for all players in that room.
     * - If destination is $WORLD (or omitted when $AGENT is null), sets backgroundMusic on $WORLD and plays for all connected players.
     */
    protected function actPlayBackground(array $args): bool
    {
        if (empty($args)) {
            return false;
        }

        $destObj  = null;
        $rawSound = '';
        $rawLoop  = null;

        if (count($args) === 1) {
            $rawSound = (string)$args[0];
        } else {
            $p0 = trim((string)$args[0]);
            $candidate = $this->resolveObject($p0);
            if ($candidate === null) {
                $evalDest = $this->evalValue($p0);
                if ($evalDest instanceof DimxObject) {
                    $candidate = $evalDest;
                } elseif (is_string($evalDest) && $evalDest !== '' && $evalDest !== $p0) {
                    $candidate = $this->world->getObjectExt($evalDest);
                }
            }

            if ($candidate !== null) {
                $destObj  = $candidate;
                $rawSound = (string)$args[1];
                $rawLoop  = $args[2] ?? null;
            } else {
                // Compact 2-arg form: PlayBackground soundFile, loop
                $rawSound = (string)$args[0];
                $rawLoop  = $args[1];
            }
        }

        $evalSound = $this->evalValue($rawSound);
        $soundFile = ($evalSound !== null && $evalSound !== false) ? (string)$evalSound : '';
        if ((str_starts_with($soundFile, '"') && str_ends_with($soundFile, '"')) ||
            (str_starts_with($soundFile, "'") && str_ends_with($soundFile, "'"))) {
            $soundFile = substr($soundFile, 1, -1);
        }
        $soundFile = trim($soundFile);

        $loop = false;
        if ($rawLoop !== null) {
            $evalLoop = $this->evalCondition((string)$rawLoop);
            $loop = !empty($evalLoop) && strtolower((string)$evalLoop) !== 'false' && (string)$evalLoop !== '0';
        }

        if ($destObj !== null) {
            return $destObj->playBackground($soundFile, $loop);
        }

        if ($this->agent instanceof DimxObject) {
            return $this->agent->playBackground($soundFile, $loop);
        }

        return $this->world->playBackground($soundFile, $loop);
    }

    /**
     * BroadcastBackground soundFile [, loop]
     * Plays background music across the entire world and stores it on $WORLD.
     */
    protected function actBroadcastBackground(array $args): bool
    {
        if (empty($args)) {
            return false;
        }
        $rawSound  = (string)$args[0];
        $evalSound = $this->evalValue($rawSound);
        $soundFile = ($evalSound !== null && $evalSound !== false) ? (string)$evalSound : '';
        if ((str_starts_with($soundFile, '"') && str_ends_with($soundFile, '"')) ||
            (str_starts_with($soundFile, "'") && str_ends_with($soundFile, "'"))) {
            $soundFile = substr($soundFile, 1, -1);
        }
        $soundFile = trim($soundFile);

        $loop = false;
        if (isset($args[1])) {
            $evalLoop = $this->evalCondition((string)$args[1]);
            $loop = !empty($evalLoop) && strtolower((string)$evalLoop) !== 'false' && (string)$evalLoop !== '0';
        }

        return $this->world->playBackground($soundFile, $loop);
    }

    /**
     * Move what, where
     */
    protected function actMove(array $args): bool
    {
        if (count($args) < 2) {
            return false;
        }

        $whatObj = $this->resolveObjectArg($args[0]);
        $whereObj = $this->resolveObjectArg($args[1]);

        if ($whatObj instanceof AdvObject && $whereObj instanceof AdvObject) {
            return $whatObj->moveTo($whereObj, $this->agent ?? $whatObj, false, true);
        }

        return false;
    }

    /**
     * DropItems [victim]
     * Drops all items carried by the target object into its enclosing container/room.
     * Matches DimensioneX ActionsRunner.actDropItems() & SmallBasic §3.9.7.
     */
    protected function actDropItems(array $args): bool
    {
        $targetName = !empty($args[0]) ? (string)$args[0] : '';
        $obj = null;
        if ($targetName !== '') {
            $obj = $this->resolveObject($targetName);
        }
        if ($obj === null) {
            $obj = ($this->agent instanceof AdvObject)
                ? $this->agent
                : (($this->owner instanceof AdvObject) ? $this->owner : null);
        }

        if ($obj === null) {
            $this->world?->log("DropItems: cannot resolve target: >{$targetName}<");
            return false;
        }

        $dest = $obj->container ?? ($obj instanceof Character ? $obj->getRoom() : null);
        if (!($dest instanceof AdvObject)) {
            $this->world?->log("DropItems: target {$obj->id} has no container to drop items into");
            return false;
        }

        $contents = array_reverse(array_values($obj->contents));
        if (!empty($contents)) {
            $agentObj = ($this->agent instanceof AdvObject) ? $this->agent : $obj;
            foreach ($contents as $what) {
                if ($what instanceof AdvObject) {
                    $what->moveTo($dest, $agentObj, false, false);
                }
            }
            if ($obj instanceof Character) {
                $obj->display(I18n::t("Everything I was carrying just slipped from my hands!"));
            }
        }

        return true;
    }

    /**
     * Kill [victim] (SmallBasic §3.9.12)
     * Removes an item, room, or NPC character from the world, or sends a player to limbo,
     * dropping carried items into the enclosing container/room.
     * Matches DimensioneX ActionsRunner.actKill().
     */
    protected function actKill(array $args = []): bool
    {
        $whoExpr = isset($args[0]) ? trim((string)$args[0]) : '';
        $o = null;

        if ($whoExpr === '') {
            if ($this->agent instanceof AdvObject) {
                $o = $this->agent;
            } elseif (is_string($this->agent) && $this->agent !== '' && $this->world !== null) {
                $o = $this->world->getObjectExt($this->agent);
            }
        } else {
            $o = $this->resolveObject($whoExpr);
            if ($o === null) {
                $evaluated = $this->evalValue($whoExpr);
                if ($evaluated instanceof DimxObject) {
                    $o = $evaluated;
                } elseif (is_string($evaluated) && trim($evaluated) !== '') {
                    $o = $this->resolveObject(trim($evaluated)) ?? $this->world?->getObjectExt(trim($evaluated));
                }
            }
        }

        if (
            $o === null
            || !($o instanceof AdvObject)
            || $o->world === null
            || ($this->world !== null && $this->world->getObjectExt($o->id) !== $o)
        ) {
            $label = $whoExpr !== '' ? $whoExpr : 'null';
            $this->world?->log("You tried to Kill a NULL object: {$label}");
            return true;
        }

        if ($o instanceof Item || $o->isanItem()) {
            $o->die(true, 0);
            return true;
        }

        if ($o instanceof Link || $o->isLink()) {
            if ($this->world !== null && $o instanceof Link) {
                return $this->world->removeLink($o);
            }
            $o->die(true, 0);
            return true;
        }

        if ($o instanceof Room || $o->isaRoom()) {
            if ($this->world !== null && $o instanceof Room) {
                return $this->world->removeRoom($o);
            }
            $o->die(true, 0);
            return true;
        }

        if ($o instanceof Character || $o->isaCharacter()) {
            $agentObj = null;
            if ($this->agent instanceof AdvObject) {
                $agentObj = $this->agent;
            } elseif (is_string($this->agent) && $this->agent !== '' && $this->world !== null) {
                $resolvedAgent = $this->world->getObjectExt($this->agent);
                if ($resolvedAgent instanceof AdvObject) {
                    $agentObj = $resolvedAgent;
                }
            }
            if ($agentObj !== null) {
                $agentName = $agentObj->getName();
                $o->display(I18n::t("You have been killed by %s", $agentName));
            }
            if ($this->world !== null) {
                $this->world->removePeople($o, !$o->isRobot(), true, null);
            } else {
                $o->die(true, 1);
            }
            return true;
        }

        throw new \RuntimeException("Could not kill object: >{$whoExpr}< - invalid type");
    }

    /**
     * SetAdd set, key, value (SmallBasic 3.9.25)
     * Appends or assigns a key-value entry to a set/array collection.
     * Matches DimensioneX ActionsRunner.actSetAdd(Dict params).
     */
    protected function actSetAdd(array $args): bool
    {
        if (count($args) < 3) {
            throw new \RuntimeException("SetAdd: missing arguments (expected: set, key, value)");
        }

        $targetExpr = trim((string)$args[0]);
        $arr = $this->resolveSetTarget($targetExpr);

        $rawKey = $this->evalValue(trim((string)$args[1]));
        $keyStr = ($rawKey instanceof DimxObject) ? (string)$rawKey->id : (string)self::formatValue($rawKey);
        $val = $this->evalValue(trim((string)$args[2]));

        $targetKey = $keyStr;
        if (!array_key_exists($keyStr, $arr)) {
            foreach (array_keys($arr) as $k) {
                if (strcasecmp((string)$k, $keyStr) === 0) {
                    $targetKey = $k;
                    break;
                }
            }
        }

        $arr[$targetKey] = $val;
        $this->writeSetBack($targetExpr, $arr);
        return true;
    }

    /**
     * SetRemove set, key (SmallBasic 3.9.27)
     * Removes an element from the specified set or array.
     * Matches DimensioneX ActionsRunner.actSetRemove(Dict params).
     */
    protected function actSetRemove(array $args): bool
    {
        if (count($args) < 2) {
            throw new \RuntimeException("SetRemove: missing arguments (expected: set, key)");
        }

        $targetExpr = trim((string)$args[0]);
        $arr = $this->resolveSetTarget($targetExpr);

        $rawKey = $this->evalValue(trim((string)$args[1]));
        $keyStr = ($rawKey instanceof DimxObject) ? (string)$rawKey->id : (string)self::formatValue($rawKey);

        $found = false;
        if (array_key_exists($keyStr, $arr)) {
            unset($arr[$keyStr]);
            $found = true;
        } elseif ((is_int($rawKey) || ($keyStr !== '' && ctype_digit($keyStr))) && array_key_exists((int)$keyStr, $arr)) {
            unset($arr[(int)$keyStr]);
            $found = true;
        } else {
            foreach (array_keys($arr) as $k) {
                if (strcasecmp((string)$k, $keyStr) === 0) {
                    unset($arr[$k]);
                    $found = true;
                    break;
                }
            }
        }

        if (!$found) {
            $this->log("SetRemove: element not found: {$keyStr} in: " . self::formatArray($arr));
            return true;
        }

        $this->writeSetBack($targetExpr, $arr);
        return true;
    }

    /**
     * Resolve a set/array variable or object property expression for SetAdd / SetRemove.
     */
    protected function resolveSetTarget(string $targetExpr): array
    {
        if (array_key_exists($targetExpr, $this->localVars) && is_array($this->localVars[$targetExpr])) {
            return $this->localVars[$targetExpr];
        }
        foreach ($this->localVars as $k => $v) {
            if (strcasecmp((string)$k, $targetExpr) === 0 && is_array($v)) {
                return $v;
            }
        }

        $arr = $this->getVariable($targetExpr);
        if (is_array($arr)) {
            return $arr;
        }

        $evalVal = $this->evalValue($targetExpr);
        if (is_array($evalVal)) {
            return $evalVal;
        }

        throw new \RuntimeException("SET argument expected");
    }

    /**
     * Write a modified set/array back to its local variable, world set/property, or object property.
     */
    protected function writeSetBack(string $targetExpr, array $arr): void
    {
        // 1. Check local variables (exact or case-insensitive)
        if (array_key_exists($targetExpr, $this->localVars)) {
            $this->localVars[$targetExpr] = $arr;
            return;
        }
        foreach (array_keys($this->localVars) as $k) {
            if (strcasecmp((string)$k, $targetExpr) === 0) {
                $this->localVars[$k] = $arr;
                return;
            }
        }

        // 2. Check object property syntax e.g. "$WORLD.mySet", "$AGENT.bag", "box.items"
        if (preg_match('/^(\$?[A-Za-z0-9_.]+(?:\([^\)]*\))?)\.([A-Za-z0-9_]+)$/', $targetExpr, $m)) {
            $objExpr = $m[1];
            $propName = $m[2];
            $obj = $this->resolveObject($objExpr);
            if ($obj === null) {
                $evalObj = $this->evalValue($objExpr);
                if ($evalObj instanceof DimxObject) {
                    $obj = $evalObj;
                }
            }
            if ($obj instanceof World) {
                if (isset($obj->sets[$propName])) {
                    $obj->sets[$propName] = $arr;
                }
                $obj->setProperty($propName, $arr);
                return;
            }
            if ($obj instanceof DimxObject) {
                $obj->setProperty($propName, $arr);
                return;
            }
        }

        // 3. World sets or properties
        if ($this->world !== null) {
            $matchedSetKey = null;
            if (array_key_exists($targetExpr, $this->world->sets)) {
                $matchedSetKey = $targetExpr;
            } else {
                foreach (array_keys($this->world->sets) as $sk) {
                    if (strcasecmp((string)$sk, $targetExpr) === 0) {
                        $matchedSetKey = $sk;
                        break;
                    }
                }
            }
            if ($matchedSetKey !== null) {
                $this->world->sets[$matchedSetKey] = $arr;
                $this->world->setProperty($matchedSetKey, $arr);
                return;
            }

            if ($this->world->hasProperty($targetExpr)) {
                $this->world->setProperty($targetExpr, $arr);
                return;
            }
        }

        // 4. Owner property
        if ($this->owner instanceof DimxObject && $this->owner->hasProperty($targetExpr)) {
            $this->owner->setProperty($targetExpr, $arr);
            return;
        }

        // Default fallback: set on world property (or localVars if no world)
        if ($this->world !== null) {
            $this->world->setProperty($targetExpr, $arr);
        } else {
            $this->localVars[$targetExpr] = $arr;
        }
    }

    /**
     * AttachEvent dest, "eventID", "attachedEventID" (SmallBasic 3.9.1)
     * Dynamically attaches (or detaches when attachedEventID is "") an event script to a game object.
     * Matches DimensioneX ActionsRunner.actAttachEvent(Dict params).
     */
    protected function actAttachEvent(array $args): bool
    {
        if (count($args) < 3) {
            throw new \RuntimeException("AttachEvent: missing arguments (expected: dest, eventID, attachedEventID)");
        }

        $destExpr = trim((string)$args[0]);
        $targetObj = $this->resolveObject($destExpr);
        if ($targetObj === null) {
            $evalDest = $this->evalValue($destExpr);
            if ($evalDest instanceof DimxObject) {
                $targetObj = $evalDest;
            } elseif (is_string($evalDest) && trim($evalDest) !== '') {
                $targetObj = $this->resolveObject(trim($evalDest))
                    ?? ($this->world?->getObjectExt(trim($evalDest)));
            }
        }

        if (!($targetObj instanceof AdvObject)) {
            throw new \RuntimeException("Unexistent target object: {$destExpr}");
        }

        $rawEventId = $this->evalValue(trim((string)$args[1]));
        $eventId = trim((string)self::formatValue($rawEventId), " \t\n\r\0\x0B\"'");
        if ($eventId === '') {
            throw new \RuntimeException("Event ID is missing");
        }

        $rawCopyFrom = $this->evalValue(trim((string)$args[2]));
        $copyFromId = trim((string)self::formatValue($rawCopyFrom), " \t\n\r\0\x0B\"'");

        if ($copyFromId === '') {
            return $targetObj->attachEvent($eventId, '', null);
        }

        $sourceEvent = $this->world?->getEvent($copyFromId);
        if (!($sourceEvent instanceof Event)) {
            throw new \RuntimeException("This is not a valid event: {$copyFromId}");
        }

        // Enforce DimensioneX rule: attaching object-specific events to players is not allowed
        if ($targetObj->isPlayer() && str_contains($sourceEvent->id, '.')) {
            $parts = explode('.', $sourceEvent->id, 2);
            $ownerPrefix = strtolower(trim($parts[0]));
            if ($ownerPrefix !== 'world' && $ownerPrefix !== '$world') {
                throw new \RuntimeException("Attaching events of specific object to players is not allowed. Please define and attach a WORLD's event");
            }
        }

        return $targetObj->attachEvent($eventId, $copyFromId, $sourceEvent);
    }

    /**
     * SaveSetting key, value (SmallBasic 3.9.23)
     * Persists a key-value setting into the world settings database/properties.
     * Matches DimensioneX ActionsRunner.actSaveSetting(Dict params).
     */
    protected function actSaveSetting(array $args): bool
    {
        if (count($args) < 2) {
            throw new \RuntimeException("SaveSetting: missing arguments (expected: key, value)");
        }

        $rawKey = $this->evalValue(trim((string)$args[0]));
        $key = trim((string)self::formatValue($rawKey), " \t\n\r\0\x0B\"'");
        if ($key === '') {
            throw new \RuntimeException("SaveSetting: key cannot be empty");
        }

        $valExpr = trim((string)$args[1]);
        $val = $this->evalValue($valExpr);
        if (!is_array($val)) {
            $varArr = $this->getVariable($valExpr);
            if (is_array($varArr)) {
                $val = $varArr;
            }
        }

        if (!is_array($val)) {
            $val = (string)self::formatValue($val);
        }

        if ($this->world !== null) {
            return $this->world->saveSetting($key, $val);
        }

        return false;
    }

    /**
     * Goal [message] (SmallBasic 3.9.10)
     * Signals that the game objective has been achieved and the adventure is completed.
     */
    protected function actGoal(array $args): bool
    {
        $agentName = ($this->agent instanceof ManageableObject)
            ? $this->agent->name
            : (is_string($this->agent) && $this->agent !== '' ? $this->agent : 'A player');

        $score = 0;
        if ($this->agent instanceof Player) {
            $this->agent->score += 10;
            $score = $this->agent->score;
        }

        $msgArg = !empty($args[0])
            ? self::formatValue($this->evalValue((string)$args[0]))
            : null;

        return $this->world->goal($agentName, $msgArg, $score);
    }

    /**
     * Journal title, link, text, categories (SmallBasic 3.9.11)
     * Prepends an entry to the top of the configured journal file (retaining the 20 most recent entries).
     * Matches DimensioneX ActionsRunner.actJournal(Dict params) and Journal.newItem().
     */
    protected function actJournal(array $args): bool
    {
        if (count($args) < 4) {
            throw new \RuntimeException("Journal: missing arguments (expected: title, link, text, categories)");
        }

        $evalStr = function (string $expr): string {
            $val = self::formatValue($this->evalValue($expr));
            // Convert literal \n sequences inside SmallBasic strings to actual newlines before Journal.newItem encodes them
            return str_replace('\\n', "\n", $val);
        };

        $title      = $evalStr((string)$args[0]);
        $link       = $evalStr((string)$args[1]);
        $what       = $evalStr((string)$args[2]);
        $categories = $evalStr((string)$args[3]);

        $engine = $this->world?->engine ?? GameEngine::$activeInstance;
        if ($engine instanceof GameEngine) {
            return $engine->writeJournalItem($title, $link, $what, $categories);
        }

        return true;
    }

    /**
     * Parse comma-separated arguments preserving quoted strings and parentheses.
     */
    protected function parseArguments(string $str, bool $stripQuotes = false): array
    {
        $str = trim($str);
        if ($str === '') {
            return [];
        }

        $args = [];
        $current = '';
        $inQuotes = false;
        $quoteChar = '';
        $parenDepth = 0;
        $len = strlen($str);

        for ($i = 0; $i < $len; $i++) {
            $char = $str[$i];
            if ($inQuotes) {
                if ($char === $quoteChar) {
                    $inQuotes = false;
                }
                $current .= $char;
            } elseif ($char === '"' || $char === "'") {
                $inQuotes = true;
                $quoteChar = $char;
                $current .= $char;
            } elseif ($char === '(') {
                $parenDepth++;
                $current .= $char;
            } elseif ($char === ')') {
                if ($parenDepth > 0) {
                    $parenDepth--;
                }
                $current .= $char;
            } elseif ($char === ',' && $parenDepth === 0) {
                $args[] = trim($current);
                $current = '';
            } else {
                $current .= $char;
            }
        }
        if (trim($current) !== '') {
            $args[] = trim($current);
        }

        if (!$stripQuotes) {
            return $args;
        }

        return array_map(function ($arg) {
            if (self::isSingleQuotedString($arg)) {
                return substr($arg, 1, -1);
            }
            return $arg;
        }, $args);
    }

    /**
     * Resolve an argument expression in Speak/Display/Print to a DimxObject (including local vars and member expressions).
     */
    protected function resolveObjectArg(mixed $s, bool $allowSys = false): ?DimxObject
    {
        if (!is_string($s)) {
            return ($s instanceof DimxObject) ? $s : null;
        }
        $t = trim($s);
        if ($t === '') {
            return null;
        }
        $upper = strtoupper($t);
        if ($allowSys && $upper === 'SYS') {
            return $this->world?->getDefaultCharacter();
        }
        $obj = $this->resolveObject($t);
        if ($obj !== null) {
            return $obj;
        }
        if ($upper === 'AGENT') {
            return ($this->agent instanceof DimxObject) ? $this->agent : null;
        }
        if ($upper === 'OWNER') {
            return ($this->owner instanceof DimxObject) ? $this->owner : null;
        }
        if ($upper === 'TARGET') {
            return ($this->target instanceof DimxObject) ? $this->target : null;
        }
        if (strpbrk($t, '.(') !== false) {
            $val = $this->evalValue($t);
            if ($val instanceof DimxObject) {
                return $val;
            }
            if (is_string($val) && $val !== '') {
                return $this->world?->getObjectExt($val);
            }
        }
        return null;
    }

    /**
     * Resolve object identifier like "$WORLD", "surfer", "box", "apple", "$AGENT", etc.
     */
    protected function resolveObject(string $name): ?DimxObject
    {
        $name = trim($name);
        $upper = strtoupper($name);

        if ($upper === '$WORLD' || $upper === 'WORLD') {
            return $this->world;
        }
        if ($upper === '$OWNER') {
            if ($this->owner instanceof DimxObject) {
                return $this->owner;
            }
            if (is_string($this->owner) && $this->owner !== '') {
                return $this->world->getObjectExt($this->owner);
            }
            return null;
        }
        if ($upper === '$AGENT') {
            if ($this->agent instanceof DimxObject) {
                return $this->agent;
            }
            if (is_string($this->agent) && $this->agent !== '') {
                return $this->world->getObjectExt($this->agent);
            }
            return null;
        }
        if ($upper === '$TARGET') {
            if ($this->target instanceof DimxObject) {
                return $this->target;
            }
            if (is_string($this->target) && $this->target !== '') {
                return $this->world->getObjectExt($this->target);
            }
            return null;
        }

        if (array_key_exists($name, $this->localVars)) {
            $lv = $this->localVars[$name];
            if ($lv instanceof DimxObject) {
                return $lv;
            }
            if (is_string($lv) && $lv !== '') {
                $obj = $this->world->getObjectExt($lv);
                if ($obj !== null) {
                    return $obj;
                }
            }
        }
        if ($this->world !== null) {
            $wv = $this->world->getProperty($name);
            if ($wv instanceof DimxObject) {
                return $wv;
            }
            if (is_string($wv) && $wv !== '') {
                $obj = $this->world->getObjectExt($wv);
                if ($obj !== null) {
                    return $obj;
                }
            }
        }

        return $this->world->getObjectExt($name);
    }

    /**
     * Normalize an optional excludeType argument (single string, SET, or ARRAY) into a list
     * of non-empty type prefix strings for getItemsIn(container [, excludeType]).
     *
     * @return array<int, string>
     */
    protected function normalizeExcludedTypes(mixed $rawExclude): array
    {
        if ($rawExclude === null || $rawExclude === false || $rawExclude === '') {
            return [];
        }
        if (is_scalar($rawExclude)) {
            if (is_bool($rawExclude)) {
                return [];
            }
            $t = trim((string)$rawExclude);
            return $t !== '' ? [$t] : [];
        }
        if (!is_array($rawExclude)) {
            return [];
        }

        $types = [];
        foreach ($rawExclude as $k => $v) {
            $isNumericKey = is_int($k) || ctype_digit((string)$k);
            if ($isNumericKey) {
                if (is_scalar($v) && !is_bool($v)) {
                    $t = trim((string)$v);
                    if ($t !== '') {
                        $types[] = $t;
                    }
                }
            } else {
                // Associative SET: NewSet("money,scroll") stores ['money' => '', 'scroll' => ''];
                // SETS section stores ['money' => 'money' or DimxObject]; SetAdd may store ['k' => 'money'] or ['money' => 1].
                if ($v === '' || $v === null || is_bool($v) || is_int($v) || is_float($v) || ($v instanceof DimxObject) || (is_string($v) && is_numeric($v))) {
                    if ($v !== false && $v !== 0) {
                        $t = trim((string)$k);
                        if ($t !== '') {
                            $types[] = $t;
                        }
                    }
                } elseif (is_string($v)) {
                    $t = trim($v);
                    if ($t !== '') {
                        $types[] = $t;
                    }
                }
            }
        }
        return $types;
    }

    /**
     * Helper to collect items directly contained inside an object (or world) into a result set,
     * optionally excluding items whose type starts with any prefix in $excludeTypes (case-insensitive).
     * Matches DimensioneX DimxParser.innerGetItemsIn() with DimensioneY excludeType extension.
     *
     * @param mixed $o Object, world, container ID, or collection element
     * @param array<string, AdvObject> &$newSet Result set indexed by item ID
     * @param array<int, string> $excludeTypes Optional list of excluded type prefixes
     */
    protected function innerGetItemsIn(mixed $o, array &$newSet, array $excludeTypes = []): void
    {
        if ($o === null) {
            return;
        }
        if (is_array($o)) {
            foreach ($o as $sub) {
                $this->innerGetItemsIn($sub, $newSet, $excludeTypes);
            }
            return;
        }
        if (is_string($o)) {
            $t = trim($o);
            if ($t === '') {
                return;
            }
            $resolved = $this->resolveObject($t);
            if ($resolved === null && $this->world !== null) {
                $resolved = $this->world->getObjectExt($t);
            }
            $o = $resolved;
            if ($o === null) {
                return;
            }
        }

        $isExcluded = static function (DimxObject $item) use ($excludeTypes): bool {
            if (empty($excludeTypes)) {
                return false;
            }
            $objType = (string)($item->getProperty('type') ?? (property_exists($item, 'type') ? $item->type : ''));
            if ($objType === '') {
                return false;
            }
            foreach ($excludeTypes as $excl) {
                if (stripos($objType, $excl) === 0) {
                    return true;
                }
            }
            return false;
        };

        if ($o instanceof World) {
            if (isset($o->items) && is_array($o->items)) {
                foreach ($o->items as $item) {
                    if (($item instanceof Item || (method_exists($item, 'isanItem') && $item->isanItem())) && !$isExcluded($item)) {
                        $newSet[$item->id] = $item;
                    }
                }
            }
            if (isset($o->contents) && is_array($o->contents)) {
                foreach ($o->contents as $item) {
                    if (($item instanceof Item || (method_exists($item, 'isanItem') && $item->isanItem())) && !$isExcluded($item)) {
                        $newSet[$item->id] = $item;
                    }
                }
            }
            return;
        }
        if ($o instanceof AdvObject) {
            $contents = $o->getContents();
            foreach ($contents as $dxo) {
                if (($dxo instanceof Item || (method_exists($dxo, 'isanItem') && $dxo->isanItem())) && !$isExcluded($dxo)) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
        }
    }

    /**
     * Converts a Java SimpleDateFormat pattern into a PHP date() format string.
     */
    protected function convertJavaDateFormatToPhp(string $javaFormat): string
    {
        if ($javaFormat === '') {
            return 'Y-m-d H:i:s';
        }
        $map = [
            'yyyy' => 'Y',
            'yy'   => 'y',
            'MMMM' => 'F',
            'MMM'  => 'M',
            'MM'   => 'm',
            'dd'   => 'd',
            'HH'   => 'H',
            'hh'   => 'h',
            'mm'   => 'i',
            'ss'   => 's',
            'EEEE' => 'l',
            'EEE'  => 'D',
            'E'    => 'D',
            'a'    => 'A',
        ];
        $pattern = '/(' . implode('|', array_map('preg_quote', array_keys($map))) . ')/';
        return preg_replace_callback($pattern, function($matches) use ($map) {
            return $map[$matches[1]] ?? $matches[1];
        }, $javaFormat);
    }

    /**
     * Traverses container/world/array and collects contained Character objects.
     * Matches DimensioneX DimxParser.funGetCharactersIn().
     *
     * @param mixed $o
     * @param array<string, Character> &$newSet
     */
    protected function innerGetCharactersIn(mixed $o, array &$newSet): void
    {
        if ($o === null) {
            return;
        }
        if (is_array($o)) {
            foreach ($o as $sub) {
                $this->innerGetCharactersIn($sub, $newSet);
            }
            return;
        }
        if (is_string($o)) {
            $t = trim($o);
            if ($t === '') {
                return;
            }
            $resolved = $this->resolveObject($t);
            if ($resolved === null && $this->world !== null) {
                $resolved = $this->world->getObjectExt($t);
            }
            $o = $resolved;
            if ($o === null) {
                return;
            }
        }
        if ($o instanceof World) {
            $contents = $o->getContents();
            foreach ($contents as $dxo) {
                if ($dxo instanceof Character || (is_object($dxo) && method_exists($dxo, 'isaCharacter') && $dxo->isaCharacter())) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
            return;
        }
        if ($o instanceof AdvObject) {
            $contents = $o->getContents();
            foreach ($contents as $dxo) {
                if ($dxo instanceof Character || (is_object($dxo) && method_exists($dxo, 'isaCharacter') && $dxo->isaCharacter())) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
        }
    }

    /**
     * Traverses container/world/array and collects contained Character objects (NPCs and Players)
     * whose name matches $lowerName case-insensitively.
     * Avoids intermediate getCharactersIn() set allocation and scans only characters/players on World.
     *
     * @param mixed $o Container object, World, container ID string, or collection of containers
     * @param string $lowerName Lowercased target character name
     * @param array<string, Character> &$newSet Result set indexed by character ID
     */
    protected function innerGetCharactersByName(mixed $o, string $lowerName, array &$newSet): void
    {
        if ($o === null || $lowerName === '') {
            return;
        }
        if (is_array($o)) {
            foreach ($o as $sub) {
                $this->innerGetCharactersByName($sub, $lowerName, $newSet);
            }
            return;
        }
        if (is_string($o)) {
            $t = trim($o);
            if ($t === '') {
                return;
            }
            $o = $this->resolveObject($t) ?? $this->world?->getObjectExt($t);
            if ($o === null) {
                return;
            }
        }

        $toLower = static fn(string $s): string =>
            function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);

        $checkChar = static function (mixed $dxo) use ($lowerName, $toLower, &$newSet): void {
            if ($dxo instanceof Character || (is_object($dxo) && method_exists($dxo, 'isaCharacter') && $dxo->isaCharacter())) {
                $charName = method_exists($dxo, 'getName') ? (string)$dxo->getName() : (string)($dxo->name ?? '');
                if ($charName !== '' && $toLower($charName) === $lowerName) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
        };

        if ($o instanceof World) {
            foreach ($o->characters as $dxo) {
                $checkChar($dxo);
            }
            foreach ($o->players as $dxo) {
                $checkChar($dxo);
            }
            return;
        }

        if ($o instanceof AdvObject) {
            foreach ($o->getContents() as $dxo) {
                $checkChar($dxo);
            }
        }
    }

    /**
     * Traverses container/world/array and collects contained Player objects.
     * Matches DimensioneX DimxParser.funGetPlayersIn().
     *
     * @param mixed $o
     * @param array<string, Player> &$newSet
     */
    protected function innerGetPlayersIn(mixed $o, array &$newSet): void
    {
        if ($o === null) {
            return;
        }
        if (is_array($o)) {
            foreach ($o as $sub) {
                $this->innerGetPlayersIn($sub, $newSet);
            }
            return;
        }
        if (is_string($o)) {
            $t = trim($o);
            if ($t === '') {
                return;
            }
            $resolved = $this->resolveObject($t);
            if ($resolved === null && $this->world !== null) {
                $resolved = $this->world->getObjectExt($t);
            }
            $o = $resolved;
            if ($o === null) {
                return;
            }
        }
        if ($o instanceof World) {
            $contents = $o->getContents();
            foreach ($contents as $dxo) {
                if ($dxo instanceof Player || (is_object($dxo) && method_exists($dxo, 'isPlayer') && $dxo->isPlayer())) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
            return;
        }
        if ($o instanceof AdvObject) {
            $contents = $o->getContents();
            foreach ($contents as $dxo) {
                if ($dxo instanceof Player || (is_object($dxo) && method_exists($dxo, 'isPlayer') && $dxo->isPlayer())) {
                    $newSet[$dxo->id] = $dxo;
                }
            }
        }
    }

    /**
     * Traverses room(s) or world and collects exiting Link objects.
     * Matches DimensioneX DimxParser.funGetLinksFrom().
     *
     * @param mixed $o
     * @param array<string, Link> &$newSet
     */
    protected function innerGetLinksFrom(mixed $o, array &$newSet): void
    {
        if ($o === null) {
            return;
        }
        if (is_array($o)) {
            foreach ($o as $sub) {
                $this->innerGetLinksFrom($sub, $newSet);
            }
            return;
        }
        if (is_string($o)) {
            $t = trim($o);
            if ($t === '') {
                return;
            }
            $resolved = $this->resolveObject($t);
            if ($resolved === null && $this->world !== null) {
                $resolved = $this->world->getObjectExt($t);
            }
            $o = $resolved;
            if ($o === null) {
                return;
            }
        }
        if ($o instanceof World) {
            if (isset($o->rooms) && is_array($o->rooms)) {
                foreach ($o->rooms as $room) {
                    $this->innerGetLinksFrom($room, $newSet);
                }
            }
            return;
        }
        if ($o instanceof Room || (is_object($o) && method_exists($o, 'isaRoom') && $o->isaRoom())) {
            $ways = method_exists($o, 'getLinks') ? $o->getLinks() : ($o->ways ?? []);
            foreach ($ways as $link) {
                if ($link instanceof Link || (is_object($link) && method_exists($link, 'isLink') && $link->isLink())) {
                    $newSet[$link->id] = $link;
                }
            }
        }
    }

    /**
     * Searches for objects inside container by primary type prefix or subtype.
     * Matches DimensioneX funGetObjectsType (§3.10.14).
     *
     * @param mixed $container Object instance, array of items/objects, room, or container ID
     * @param string $type The type prefix or subtype to match
     * @param bool $matchSubtype If true, matches dotted subtype parts; if false, prefix match
     * @return array<string, DimxObject>
     */
    protected function funGetObjectsType(mixed $container, string $type, bool $matchSubtype = false): array
    {
        $newSet = [];
        if ($type === '' || $container === null) {
            return $newSet;
        }

        $checkObject = function(mixed $dxo) use (&$newSet, $type, $matchSubtype): void {
            if (!($dxo instanceof DimxObject)) {
                if (is_string($dxo) && $dxo !== '' && $this->world !== null) {
                    $dxo = $this->world->getObjectExt($dxo);
                }
            }
            if ($dxo instanceof DimxObject) {
                $objType = (string)($dxo->getProperty('type') ?? (property_exists($dxo, 'type') ? $dxo->type : ''));
                if ($matchSubtype) {
                    $parts = explode('.', $objType);
                    foreach ($parts as $p) {
                        if (strcasecmp(trim($p), $type) === 0) {
                            $newSet[$dxo->id] = $dxo;
                            break;
                        }
                    }
                } else {
                    if (stripos($objType, $type) === 0) {
                        $newSet[$dxo->id] = $dxo;
                    }
                }
            }
        };

        if (is_array($container)) {
            foreach ($container as $elem) {
                $checkObject($elem);
            }
            return $newSet;
        }

        if (is_string($container)) {
            $resolved = $this->resolveObject($container);
            if ($resolved === null && $this->world !== null) {
                $resolved = $this->world->getObjectExt($container);
            }
            $container = $resolved;
        }

        if ($container instanceof AdvObject) {
            $contents = $container->getContents();
            foreach ($contents as $dxo) {
                $checkObject($dxo);
            }
        } elseif ($container instanceof World) {
            if (isset($container->items) && is_array($container->items)) {
                foreach ($container->items as $dxo) {
                    $checkObject($dxo);
                }
            }
        }

        return $newSet;
    }

    /**
     * Return the first object inside $container whose type starts with $type (case-insensitive),
     * or null if none matches. Short-circuits on the first match without allocating an intermediate set.
     */
    protected function funGetContainedType(mixed $container, string $type): ?DimxObject
    {
        if ($type === '' || $container === null) {
            return null;
        }

        $matchObject = function (mixed $dxo) use ($type): ?DimxObject {
            if (!($dxo instanceof DimxObject)) {
                if (is_string($dxo) && $dxo !== '' && $this->world !== null) {
                    $dxo = $this->world->getObjectExt($dxo);
                }
            }
            if ($dxo instanceof DimxObject) {
                $objType = (string)($dxo->getProperty('type') ?? (property_exists($dxo, 'type') ? $dxo->type : ''));
                if ($objType !== '' && stripos($objType, $type) === 0) {
                    return $dxo;
                }
            }
            return null;
        };

        if (is_array($container)) {
            foreach ($container as $elem) {
                $matched = $matchObject($elem);
                if ($matched !== null) {
                    return $matched;
                }
            }
            return null;
        }

        if (is_string($container)) {
            $t = trim($container);
            if ($t === '') {
                return null;
            }
            $container = $this->resolveObject($t) ?? $this->world?->getObjectExt($t);
            if ($container === null) {
                return null;
            }
        }

        if ($container instanceof AdvObject) {
            foreach ($container->getContents() as $dxo) {
                $matched = $matchObject($dxo);
                if ($matched !== null) {
                    return $matched;
                }
            }
        } elseif ($container instanceof World) {
            if (isset($container->items) && is_array($container->items)) {
                foreach ($container->items as $dxo) {
                    $matched = $matchObject($dxo);
                    if ($matched !== null) {
                        return $matched;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Check whether $container contains at least one object whose type starts with $type (case-insensitive).
     * When $recursive is true, also searches recursively inside contained items (short-circuiting on first match).
     */
    protected function funContainsType(mixed $container, string $type, bool $recursive = false): bool
    {
        if ($type === '' || $container === null) {
            return false;
        }
        if (!$recursive) {
            return $this->funGetContainedType($container, $type) !== null;
        }
        $visited = [];
        return $this->containsTypeRecursive($container, $type, $visited);
    }

    /**
     * Cycle-safe recursive helper for funContainsType(..., true).
     *
     * @param array<int, bool> $visited Visited object IDs (spl_object_id)
     */
    private function containsTypeRecursive(mixed $container, string $type, array &$visited): bool
    {
        if ($container === null) {
            return false;
        }
        if (is_string($container)) {
            $t = trim($container);
            if ($t === '') {
                return false;
            }
            $container = $this->resolveObject($t) ?? $this->world?->getObjectExt($t);
            if ($container === null) {
                return false;
            }
        }

        if (is_object($container)) {
            $oid = spl_object_id($container);
            if (isset($visited[$oid])) {
                return false;
            }
            $visited[$oid] = true;
        }

        if ($this->funGetContainedType($container, $type) !== null) {
            return true;
        }

        $isItemObj = static fn(mixed $o): bool =>
            ($o instanceof Item) || (is_object($o) && method_exists($o, 'isanItem') && $o->isanItem());

        if (is_array($container)) {
            foreach ($container as $elem) {
                if (is_string($elem) && $elem !== '') {
                    $elem = $this->resolveObject($elem) ?? $this->world?->getObjectExt($elem);
                }
                if ($elem instanceof AdvObject) {
                    foreach ($elem->getContents() as $child) {
                        if ($isItemObj($child) && $this->containsTypeRecursive($child, $type, $visited)) {
                            return true;
                        }
                    }
                } elseif ($elem instanceof World && isset($elem->items) && is_array($elem->items)) {
                    foreach ($elem->items as $child) {
                        if ($isItemObj($child) && $this->containsTypeRecursive($child, $type, $visited)) {
                            return true;
                        }
                    }
                }
            }
            return false;
        }

        if ($container instanceof AdvObject) {
            foreach ($container->getContents() as $child) {
                if ($isItemObj($child) && $this->containsTypeRecursive($child, $type, $visited)) {
                    return true;
                }
            }
        } elseif ($container instanceof World && isset($container->items) && is_array($container->items)) {
            foreach ($container->items as $child) {
                if ($isItemObj($child) && $this->containsTypeRecursive($child, $type, $visited)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Checks if a string has unbalanced parentheses outside of quoted string literals.
     */
    protected function hasUnbalancedParens(string $s): bool
    {
        $len = strlen($s);
        $depth = 0;
        $inQuote = false;
        $quoteChar = '';
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($inQuote) {
                if ($ch === $quoteChar) {
                    $inQuote = false;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $inQuote = true;
                $quoteChar = $ch;
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth < 0) {
                    return true;
                }
            }
        }
        return ($depth !== 0);
    }

    /**
     * Evaluate condition expression like "$WORLD.mode <> 1" or "open = 0"
     */
    protected function evalCondition(string $expr): mixed
    {
        return $this->evalValue($expr);
    }

    /**
     * Split expression at top-level logical keyword (AND / OR) outside parentheses and quotes.
     */
    protected function splitTopLevelLogical(string $expr, string $keyword): ?array
    {
        $len = strlen($expr);
        $parenDepth = 0;
        $inQuote = false;
        $quoteChar = '';
        $kwLen = strlen($keyword);

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];

            if ($inQuote) {
                if ($ch === $quoteChar) {
                    $inQuote = false;
                }
                continue;
            }

            if ($ch === '"' || $ch === "'") {
                $inQuote = true;
                $quoteChar = $ch;
                continue;
            }

            if ($ch === '(') {
                $parenDepth++;
                continue;
            }
            if ($ch === ')') {
                if ($parenDepth > 0) {
                    $parenDepth--;
                }
                continue;
            }

            if ($parenDepth === 0) {
                if (strcasecmp(substr($expr, $i, $kwLen), $keyword) === 0) {
                    $beforeOk = ($i === 0) || ctype_space($expr[$i - 1]) || $expr[$i - 1] === ')';
                    $afterPos = $i + $kwLen;
                    $afterOk = ($afterPos >= $len) || ctype_space($expr[$afterPos]) || $expr[$afterPos] === '(';

                    if ($beforeOk && $afterOk) {
                        return [
                            substr($expr, 0, $i),
                            substr($expr, $afterPos),
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Check if string is completely wrapped in balanced matching parentheses.
     */
    protected static function isFullyEnclosedInParens(string $s): bool
    {
        $len = strlen($s);
        if ($len < 2 || $s[0] !== '(' || $s[$len - 1] !== ')') {
            return false;
        }
        $depth = 0;
        for ($i = 0; $i < $len - 1; $i++) {
            if ($s[$i] === '(') {
                $depth++;
            } elseif ($s[$i] === ')') {
                $depth--;
                if ($depth === 0) {
                    return false;
                }
            }
        }
        return $depth === 1;
    }

    protected function splitTopLevelBinary(string $expr, array $operators, bool $rightmost = false): ?array
    {
        $len = strlen($expr);
        $parenDepth = 0;
        $inQuote = false;
        $quoteChar = '';
        $lastMatch = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];

            if ($inQuote) {
                if ($ch === $quoteChar) {
                    $inQuote = false;
                }
                continue;
            }

            if ($ch === '"' || $ch === "'") {
                $inQuote = true;
                $quoteChar = $ch;
                continue;
            }

            if ($ch === '(') {
                $parenDepth++;
                continue;
            }
            if ($ch === ')') {
                if ($parenDepth > 0) {
                    $parenDepth--;
                }
                continue;
            }

            if ($parenDepth === 0) {
                foreach ($operators as $op) {
                    $opLen = strlen($op);
                    $isWordOp = ctype_alpha($op[0]);
                    $matched = $isWordOp
                        ? (strcasecmp(substr($expr, $i, $opLen), $op) === 0)
                        : (substr($expr, $i, $opLen) === $op);
                    if ($matched) {
                        if ($isWordOp) {
                            $beforeOk = ($i === 0) || !preg_match('/[A-Za-z0-9_$]/', $expr[$i - 1]);
                            $afterPos = $i + $opLen;
                            $afterOk = ($afterPos >= $len) || !preg_match('/[A-Za-z0-9_$]/', $expr[$afterPos]);
                            if (!$beforeOk || !$afterOk) {
                                continue;
                            }
                        } elseif ($op === '+' || $op === '-') {
                            $prevIdx = $i - 1;
                            while ($prevIdx >= 0 && ctype_space($expr[$prevIdx])) {
                                $prevIdx--;
                            }
                            if ($prevIdx < 0 || in_array($expr[$prevIdx], ['+', '-', '*', '/', '^', '&', '=', '<', '>', ','], true)) {
                                continue;
                            }
                            // Also skip if immediately preceded by 'Mod' keyword
                            $beforeStr = substr($expr, 0, $prevIdx + 1);
                            if (preg_match('/(?:^|[^A-Za-z0-9_$])mod$/i', $beforeStr)) {
                                continue;
                            }
                        }
                        $match = [
                            substr($expr, 0, $i),
                            $isWordOp ? strtoupper($op) : $op,
                            substr($expr, $i + $opLen),
                        ];
                        if (!$rightmost) {
                            return $match;
                        }
                        $lastMatch = $match;
                        break;
                    }
                }
            }
        }

        return $lastMatch;
    }

    public static function isSingleQuotedString(string $val): bool
    {
        $len = strlen($val);
        if ($len < 2) {
            return false;
        }
        $quote = $val[0];
        if ($quote !== '"' && $quote !== "'") {
            return false;
        }
        if ($val[$len - 1] !== $quote) {
            return false;
        }
        for ($i = 1; $i < $len - 1; $i++) {
            if ($val[$i] === '\\') {
                $i++;
                continue;
            }
            if ($val[$i] === $quote) {
                return false;
            }
        }
        return true;
    }

    /**
     * Format an array into a SmallBasic string representation: [key1=val,key2=val,...]
     */
    public static function formatArray(array $arr, int $depth = 0): string
    {
        if ($depth > 10) {
            return '[...]';
        }
        $parts = [];
        foreach ($arr as $k => $v) {
            $parts[] = $k . '=' . self::formatValue($v, $depth + 1);
        }
        return '[' . implode(',', $parts) . ']';
    }

    /**
     * Format any value into its SmallBasic string representation.
     */
    public static function formatValue(mixed $val, int $depth = 0): string
    {
        if ($val === null) {
            return '';
        }
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        if (is_array($val)) {
            return self::formatArray($val, $depth);
        }
        if (is_object($val)) {
            if ($val instanceof Image) {
                return $val->toHtml();
            }
            if ($val instanceof DimxObject) {
                return $val->name ?: $val->id;
            }
            if (method_exists($val, '__toString')) {
                return (string)$val;
            }
            return get_class($val);
        }
        return (string)$val;
    }

    /**
     * Compare equality of two operands taking into account DimxObject instances,
     * player account IDs (numericId / nickname), and scalar values.
     */
    public static function compareEquality(mixed $left, mixed $right): bool
    {
        if ($left === $right) {
            return true;
        }

        if ($left === null || $right === null) {
            if ($left === null && $right === null) {
                return true;
            }
            $other = ($left === null) ? $right : $left;
            if ($other === '' || $other === 0 || $other === 0.0 || $other === false) {
                return true;
            }
            return false;
        }

        // Both are DimxObjects
        if ($left instanceof DimxObject && $right instanceof DimxObject) {
            // Same object ID
            if ($left->id !== '' && $left->id === $right->id) {
                return true;
            }
            // For Player instances, compare database account numericId or nickname
            if ($left instanceof Player && $right instanceof Player) {
                if ($left->numericId !== null && $right->numericId !== null && (int)$left->numericId > 0) {
                    if ((int)$left->numericId === (int)$right->numericId) {
                        return true;
                    }
                }
                if ($left->name !== '' && $right->name !== '') {
                    if (strcasecmp($left->name, $right->name) === 0) {
                        return true;
                    }
                }
            }
            // Same class and same non-empty name
            if (get_class($left) === get_class($right) && $left->name !== '' && $right->name !== '') {
                if (strcasecmp($left->name, $right->name) === 0) {
                    return true;
                }
            }
            return false;
        }

        // One is DimxObject and the other is a scalar
        if ($left instanceof DimxObject && is_scalar($right)) {
            return self::compareObjectToScalar($left, $right);
        }
        if ($right instanceof DimxObject && is_scalar($left)) {
            return self::compareObjectToScalar($right, $left);
        }

        // Numeric comparison
        if (is_numeric($left) && is_numeric($right)) {
            return (float)$left == (float)$right;
        }

        // Boolean comparison
        if (is_bool($left) || is_bool($right)) {
            $toBool = function ($v) {
                if (is_bool($v)) return $v;
                if (is_numeric($v)) return (int)$v !== 0;
                if (is_string($v)) {
                    $u = strtoupper(trim($v));
                    if ($u === 'FALSE' || $u === '0' || $u === '') return false;
                    if ($u === 'TRUE' || $u === '1') return true;
                }
                return (bool)$v;
            };
            return $toBool($left) === $toBool($right);
        }

        // String comparison
        return (string)$left === (string)$right;
    }

    public static function compareObjectToScalar(DimxObject $obj, mixed $val): bool
    {
        $str = trim((string)$val, "\"' \t");
        if ($obj->id !== '' && strcasecmp($obj->id, $str) === 0) {
            return true;
        }
        if ($obj->name !== '' && strcasecmp($obj->name, $str) === 0) {
            return true;
        }
        if ($obj instanceof Player && is_numeric($val) && $obj->numericId !== null && (int)$obj->numericId > 0) {
            return (int)$obj->numericId === (int)$val;
        }
        return false;
    }

    /**
     * Evaluate expression or literal into a PHP scalar value.
     */
    public function evalValue(string $val): mixed
    {
        return ExpressionParser::evaluate($this, $val);
    }

    /**
     * Resolve a bare identifier (special system var, local/world variable, or world object).
     * Undefined identifiers evaluate to null (matching DimxParser.java:929-938).
     */
    public function resolveIdentifier(string $name): mixed
    {
        $upper = strtoupper($name);
        if ($upper === '$WORLD') {
            return $this->world;
        }
        if ($upper === '$OWNER') {
            return $this->owner;
        }
        if ($upper === '$AGENT') {
            return $this->agent;
        }
        if ($upper === '$TARGET') {
            return $this->target;
        }

        if ($this->hasVariable($name)) {
            return $this->getVariable($name);
        }

        if (!str_starts_with($name, '$') && $this->world !== null) {
            $obj = $this->world->getObjectExt($name);
            if ($obj !== null) {
                return $obj;
            }
        }

        return null;
    }

    /**
     * Evaluate a built-in function, local/world array indexing, or custom SmallBasic Function/Sub call.
     */
    public function evalFunctionOrArrayCall(string $fn, string $argStr): mixed
    {
        $argStr = trim($argStr);
        {

            // Built-in NOT( expr )
            if (strcasecmp($fn, 'NOT') === 0) {
                if ($argStr === '') {
                    return 1;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalCondition($targetExpr);
                $toBool = function ($v) {
                    if (is_bool($v)) return $v;
                    if (is_numeric($v)) return (int)$v !== 0;
                    if (is_string($v)) {
                        $u = strtoupper(trim($v));
                        if ($u === 'FALSE' || $u === '0' || $u === '') return false;
                        if ($u === 'TRUE' || $u === '1') return true;
                    }
                    return (bool)$v;
                };
                return $toBool($val) ? 0 : 1;
            }

            // Built-in Asc( c )
            if (strcasecmp($fn, 'Asc') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                return ($s !== '') ? ord($s[0]) : -1;
            }

            // Built-in Chr( n )
            if (strcasecmp($fn, 'Chr') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? (int)$this->evalValue($args[0]) : 0;
                return chr($n & 0xFF);
            }

            // Built-in LCase( string )
            if (strcasecmp($fn, 'LCase') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                return strtolower($s);
            }

            // Built-in UCase( string )
            if (strcasecmp($fn, 'UCase') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                return strtoupper($s);
            }

            // Built-in Len( string )
            if (strcasecmp($fn, 'Len') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                return strlen($s);
            }

            // Built-in Left( string, nchars )
            if (strcasecmp($fn, 'Left') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $len = isset($args[1]) ? (int)$this->evalValue($args[1]) : 0;
                if ($len <= 0) {
                    return '';
                }
                if ($len >= strlen($s)) {
                    return $s;
                }
                return substr($s, 0, $len);
            }

            // Built-in Right( string, nchars )
            if (strcasecmp($fn, 'Right') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $len = isset($args[1]) ? (int)$this->evalValue($args[1]) : 0;
                if ($len <= 0) {
                    return '';
                }
                if ($len >= strlen($s)) {
                    return $s;
                }
                return substr($s, -$len);
            }

            // Built-in Mid( string, start [, nchars] )
            if (strcasecmp($fn, 'Mid') === 0) {
                $args = $this->parseArguments($argStr);
                $s = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $start = isset($args[1]) ? (int)$this->evalValue($args[1]) : 1;
                $startIdx = $start - 1; // 1-based index in SmallBasic
                if ($startIdx < 0) {
                    $startIdx = 0;
                }
                if ($startIdx >= strlen($s)) {
                    return '';
                }
                if (isset($args[2])) {
                    $nchars = (int)$this->evalValue($args[2]);
                    if ($nchars <= 0) {
                        return '';
                    }
                    return substr($s, $startIdx, $nchars);
                }
                return substr($s, $startIdx);
            }

            // Built-in Replace( haystack, needle, replacement )
            if (strcasecmp($fn, 'Replace') === 0) {
                $args = $this->parseArguments($argStr);
                $haystack = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $arg1 = isset($args[1]) ? $this->evalValue($args[1]) : '';
                if (is_array($arg1)) {
                    foreach ($arg1 as $search => $replace) {
                        if ((string)$search !== '') {
                            $haystack = str_ireplace((string)$search, self::formatValue($replace), $haystack);
                        }
                    }
                    return $haystack;
                }
                $needle = self::formatValue($arg1);
                $replacement = isset($args[2]) ? self::formatValue($this->evalValue($args[2])) : '';
                if ($needle === '') {
                    return $haystack;
                }
                // DimensioneX funReplace uses case-insensitive string replacement (Utils.stringReplace ignorecase=true)
                return str_ireplace($needle, $replacement, $haystack);
            }

            // Built-in Format( number, strFormat )
            if (strcasecmp($fn, 'Format') === 0) {
                $args = $this->parseArguments($argStr);
                $num = isset($args[0]) ? $this->evalValue($args[0]) : 0;
                $fmt = isset($args[1]) ? (string)$this->evalValue($args[1]) : '';
                if ($fmt === '') {
                    return (string)$num;
                }
                try {
                    return sprintf($fmt, $num);
                } catch (\Throwable $e) {
                    return (string)$num;
                }
            }

            // Built-in InStr( haystack, needle [, startpos] )
            if (strcasecmp($fn, 'InStr') === 0) {
                $args = $this->parseArguments($argStr);
                $haystack = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $needle = isset($args[1]) ? self::formatValue($this->evalValue($args[1])) : '';
                if ($needle === '') {
                    return 0;
                }
                $startPos = isset($args[2]) ? (int)$this->evalValue($args[2]) : 1;
                $startIdx = $startPos - 1; // 1-based index in SmallBasic
                if ($startIdx < 0) {
                    $startIdx = 0;
                }
                if ($startIdx >= strlen($haystack)) {
                    return 0;
                }
                $pos = stripos($haystack, $needle, $startIdx);
                return ($pos !== false) ? ($pos + 1) : 0;
            }

            // Built-in InStrCount( haystack, needle )
            if (strcasecmp($fn, 'InStrCount') === 0) {
                $args = $this->parseArguments($argStr);
                $haystack = isset($args[0]) ? self::formatValue($this->evalValue($args[0])) : '';
                $needle = isset($args[1]) ? self::formatValue($this->evalValue($args[1])) : '';
                $tl = strlen($haystack);
                $sl = strlen($needle);
                if ($sl === 0 || $tl < $sl) {
                    return 0;
                }
                $count = 0;
                for ($i = 0; $i <= $tl - $sl; $i++) {
                    if (strcasecmp(substr($haystack, $i, $sl), $needle) === 0) {
                        $count++;
                    }
                }
                return $count;
            }

            // Built-in Abs( n )
            if (strcasecmp($fn, 'Abs') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? $this->evalValue($args[0]) : 0;
                return is_numeric($n) ? abs($n + 0) : 0;
            }

            // Built-in Int( n )
            if (strcasecmp($fn, 'Int') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? $this->evalValue($args[0]) : 0;
                return (int)$n;
            }

            // Built-in Log( number )
            if (strcasecmp($fn, 'Log') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? (float)$this->evalValue($args[0]) : 0.0;
                return ($n > 0) ? log($n) : 0.0;
            }

            // Built-in Rnd()
            if (strcasecmp($fn, 'Rnd') === 0) {
                return (float)mt_rand() / (float)mt_getrandmax();
            }

            // Built-in Round( number [, decimals] )
            if (strcasecmp($fn, 'Round') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? (float)$this->evalValue($args[0]) : 0.0;
                $decimals = isset($args[1]) ? (int)$this->evalValue($args[1]) : 0;
                $res = round($n, $decimals);
                return ($decimals <= 0) ? (int)$res : $res;
            }

            // Built-in Sqr( x )
            if (strcasecmp($fn, 'Sqr') === 0) {
                $args = $this->parseArguments($argStr);
                $n = isset($args[0]) ? (float)$this->evalValue($args[0]) : 0.0;
                return ($n >= 0) ? sqrt($n) : 0.0;
            }

            // Built-in SetLen( collection )
            if (strcasecmp($fn, 'SetLen') === 0) {
                $argVal = $this->evalValue($argStr);
                if (is_array($argVal)) {
                    return count($argVal);
                }
                $arr = $this->getVariable($argStr);
                if (is_array($arr)) {
                    return count($arr);
                }
                return -1;
            }

            // Built-in SetContainsKey( set, key )
            if (strcasecmp($fn, 'SetContainsKey') === 0) {
                $args = $this->parseArguments($argStr);
                $rawSet = isset($args[0]) ? $this->evalValue($args[0]) : null;
                if (!is_array($rawSet) && isset($args[0])) {
                    $arr = $this->getVariable($args[0]);
                    if (is_array($arr)) {
                        $rawSet = $arr;
                    }
                }
                if (!is_array($rawSet)) {
                    return false;
                }

                $keyVal = isset($args[1]) ? $this->evalValue($args[1]) : '';
                if ($keyVal instanceof DimxObject) {
                    $searchKey = (string)$keyVal->id;
                } elseif ($keyVal === null) {
                    $searchKey = '';
                } else {
                    $searchKey = (string)$keyVal;
                }

                if (array_key_exists($searchKey, $rawSet)) {
                    return true;
                }
                foreach (array_keys($rawSet) as $k) {
                    if (strcasecmp((string)$k, $searchKey) === 0) {
                        return true;
                    }
                }
                return false;
            }

            // Built-in Split( valuestring, separatorstring )
            if (strcasecmp($fn, 'Split') === 0) {
                $args = $this->parseArguments($argStr);
                $str = (string)$this->evalValue($args[0] ?? '');
                $sep = isset($args[1]) ? (string)$this->evalValue($args[1]) : ',';
                if ($sep === '') {
                    return [1 => $str];
                }
                $exploded = explode($sep, $str);
                $res = [];
                $idx = 1;
                foreach ($exploded as $item) {
                    $res[$idx++] = $item;
                }
                return $res;
            }

            // Built-in NewArray( [string] )
            if (strcasecmp($fn, 'NewArray') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $raw = $this->evalValue($argStr);
                $str = is_string($raw) ? trim($raw, "\"'") : (string)$raw;
                if ($str === '') {
                    return [];
                }
                $parts = array_map('trim', explode(',', $str));
                $res = [];
                $idx = 1;
                foreach ($parts as $p) {
                    $res[$idx++] = $p;
                }
                return $res;
            }

            // Built-in Copy( array_or_set )
            if (strcasecmp($fn, 'Copy') === 0) {
                $rawVal = $this->evalValue($argStr);
                if (!is_array($rawVal)) {
                    $arr = $this->getVariable($argStr);
                    if (is_array($arr)) {
                        $rawVal = $arr;
                    }
                }
                if (!is_array($rawVal)) {
                    return $rawVal;
                }
                $deepCopy = function(array $in) use (&$deepCopy): array {
                    $out = [];
                    foreach ($in as $k => $v) {
                        $out[$k] = is_array($v) ? $deepCopy($v) : $v;
                    }
                    return $out;
                };
                return $deepCopy($rawVal);
            }

            // Built-in NewSet( [string] )
            if (strcasecmp($fn, 'NewSet') === 0) {
                if ($argStr === '' || $argStr === '""' || $argStr === "''") {
                    return [];
                }
                $raw = $this->evalValue($argStr);
                $str = is_string($raw) ? trim($raw, "\"'") : (string)$raw;
                if ($str === '') {
                    return [];
                }
                $parts = explode(',', $str);
                $res = [];
                foreach ($parts as $part) {
                    if ($part === '') {
                        continue;
                    }
                    if (str_contains($part, '=')) {
                        [$k, $v] = explode('=', $part, 2);
                        $k = str_replace(['!1!', '!2!'], [',', '='], trim($k));
                        $v = str_replace(['!1!', '!2!'], [',', '='], trim($v));
                        if (is_numeric($v)) {
                            $v = str_contains($v, '.') ? (float)$v : (int)$v;
                        }
                        $res[$k] = $v;
                    } else {
                        $k = str_replace(['!1!', '!2!'], [',', '='], trim($part));
                        $res[$k] = '';
                    }
                }
                uksort($res, 'strcasecmp');
                return $res;
            }

            // Built-in SetIndexOf( setarray, value )
            if (strcasecmp($fn, 'SetIndexOf') === 0) {
                $args = $this->parseArguments($argStr);
                $rawColl = isset($args[0]) ? $this->evalValue($args[0]) : null;
                if (!is_array($rawColl) && isset($args[0])) {
                    $arr = $this->getVariable($args[0]);
                    if (is_array($arr)) {
                        $rawColl = $arr;
                    }
                }
                if (!is_array($rawColl)) {
                    return 0;
                }
                $searchVal = isset($args[1]) ? $this->evalValue($args[1]) : null;
                $searchStr = ($searchVal instanceof DimxObject) ? (string)$searchVal->id : (string)$searchVal;
                $idx = 1;
                foreach ($rawColl as $elem) {
                    $elemStr = ($elem instanceof DimxObject) ? (string)$elem->id : (string)$elem;
                    if (strcasecmp($searchStr, $elemStr) === 0) {
                        return $idx;
                    }
                    $idx++;
                }
                return 0;
            }

            // Built-in SetKey( set, n )
            if (strcasecmp($fn, 'SetKey') === 0) {
                $args = $this->parseArguments($argStr);
                $rawSet = isset($args[0]) ? $this->evalValue($args[0]) : null;
                if (!is_array($rawSet) && isset($args[0])) {
                    $arr = $this->getVariable($args[0]);
                    if (is_array($arr)) {
                        $rawSet = $arr;
                    }
                }
                if (!is_array($rawSet)) {
                    return '';
                }
                $n = isset($args[1]) ? (int)$this->evalValue($args[1]) : 0;
                $keys = array_keys($rawSet);
                if ($n >= 1 && $n <= count($keys)) {
                    return (string)$keys[$n - 1];
                }
                return '';
            }

            // Built-in SetKeys( set )
            if (strcasecmp($fn, 'SetKeys') === 0) {
                $rawSet = $this->evalValue($argStr);
                if (!is_array($rawSet)) {
                    $arr = $this->getVariable($argStr);
                    if (is_array($arr)) {
                        $rawSet = $arr;
                    }
                }
                if (!is_array($rawSet)) {
                    return [];
                }
                $keys = array_keys($rawSet);
                $res = [];
                $idx = 1;
                foreach ($keys as $k) {
                    $res[$idx++] = (string)$k;
                }
                return $res;
            }

            // Built-in Exists (matches DimxParser.funExists: world.getObjectExt(p1) -> o != null && o.world != null)
            if (strcasecmp($fn, 'Exists') === 0) {
                $targetObj = $this->evalValue($argStr);
                if ($targetObj === null || $targetObj === '' || $targetObj === '(empty)') {
                    return false;
                }
                if ($targetObj instanceof World) {
                    return ($this->world === null || $targetObj === $this->world);
                }
                if ($targetObj instanceof DimxObject) {
                    if ($targetObj->world === null) {
                        return false;
                    }
                    if ($this->world !== null) {
                        return ($targetObj->world === $this->world
                            && $this->world->getObjectExt($targetObj->id) === $targetObj);
                    }
                    return true;
                }
                if (is_string($targetObj)) {
                    $resolved = $this->world?->getObjectExt($targetObj);
                    return ($resolved !== null && $resolved->world !== null);
                }
                return false;
            }

            // Built-in RndInt
            if (strcasecmp($fn, 'RndInt') === 0) {
                $args = $this->parseArguments($argStr);
                if (count($args) === 1) {
                    $max = (int)$this->evalValue($args[0]);
                    return rand(1, max(1, $max));
                }
                $min = (int)$this->evalValue($args[0] ?? 1);
                $max = (int)$this->evalValue($args[1] ?? 1);
                return rand($min, $max);
            }

            // Built-in RndSet( aSet )
            if (strcasecmp($fn, 'RndSet') === 0) {
                $arg = trim($argStr);
                $set = $this->evalValue($arg);
                if (!is_array($set)) {
                    $setName = str_starts_with($arg, '$WORLD.') ? substr($arg, 7) : $arg;
                    $set = $this->getVariable($setName)
                        ?? ($this->world->sets[$setName] ?? $this->world->getProperty($setName) ?? null);
                }
                if (is_array($set) && !empty($set)) {
                    $keys = array_keys($set);
                    $randKey = $keys[array_rand($keys)];
                    $val = $set[$randKey];
                    if ($val !== '' && $val !== null) {
                        return $val;
                    }
                    return is_int($randKey) ? $val : $randKey;
                }
                return '';
            }

            // Built-in NewImage
            if (strcasecmp($fn, 'NewImage') === 0) {
                $niArgs = $this->parseArguments($argStr, false);
                $rawUrl = $niArgs[0] ?? '';
                $evalUrl = $this->evalValue($rawUrl);
                $url = is_string($evalUrl) ? trim($evalUrl, "\"'") : (string)$evalUrl;
                $width = isset($niArgs[1]) ? (int)$this->evalValue($niArgs[1]) : 0;
                $height = isset($niArgs[2]) ? (int)$this->evalValue($niArgs[2]) : 0;
                if ($this->world !== null && !empty($this->world->imagesFolder)
                    && !str_starts_with($url, 'http://') && !str_starts_with($url, 'https://') && !str_starts_with($url, '/') && $url !== '') {
                    $url = rtrim($this->world->imagesFolder, '/') . '/' . ltrim($url, '/');
                }
                return new Image($url, $width, $height);
            }

            // Built-in NewItem( container, name, descr, image, attributes )
            if (strcasecmp($fn, 'NewItem') === 0) {
                $niArgs = $this->parseArguments($argStr, false);
                return $this->createNewItem(
                    $niArgs[0] ?? '',
                    $niArgs[1] ?? '',
                    $niArgs[2] ?? '',
                    $niArgs[3] ?? '',
                    $niArgs[4] ?? ''
                );
            }

            // Built-in NewCharacter( room, name, descr, image, attributes )
            if (strcasecmp($fn, 'NewCharacter') === 0) {
                $ncArgs = $this->parseArguments($argStr, false);
                return $this->createNewCharacter(
                    $ncArgs[0] ?? '',
                    $ncArgs[1] ?? '',
                    $ncArgs[2] ?? '',
                    $ncArgs[3] ?? '',
                    $ncArgs[4] ?? ''
                );
            }

            // Built-in NewLink( from, to, orientation, bidirectional, name, description, image, attributes )
            if (strcasecmp($fn, 'NewLink') === 0) {
                $nlArgs = $this->parseArguments($argStr, false);
                return $this->createNewLink(
                    $nlArgs[0] ?? '',
                    $nlArgs[1] ?? '',
                    $nlArgs[2] ?? '',
                    $nlArgs[3] ?? '',
                    $nlArgs[4] ?? '',
                    $nlArgs[5] ?? '',
                    $nlArgs[6] ?? '',
                    $nlArgs[7] ?? ''
                );
            }

            // Built-in NewRoom( name )
            if (strcasecmp($fn, 'NewRoom') === 0) {
                if (trim($argStr) === '') {
                    throw new \RuntimeException("NewRoom: missing room name argument");
                }
                $nrArgs = $this->parseArguments($argStr, false);
                return $this->createNewRoom($nrArgs[0] ?? $argStr);
            }

            // Built-in getItemsIn( object_or_collection [, excludeType] )
            if (strcasecmp($fn, 'getItemsIn') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $argVal = $this->evalValue($targetExpr);
                if (!is_array($argVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $argVal = $arr;
                    }
                }

                $excludeTypes = [];
                if (isset($rawArgs[1])) {
                    $exclExpr = $rawArgs[1];
                    $exclVal = $this->evalValue($exclExpr);
                    if (!is_array($exclVal)) {
                        $exclArr = $this->getVariable($exclExpr);
                        if (is_array($exclArr)) {
                            $exclVal = $exclArr;
                        }
                    }
                    $excludeTypes = $this->normalizeExcludedTypes($exclVal);
                }

                $newSet = [];
                if (is_array($argVal)) {
                    foreach ($argVal as $elem) {
                        $this->innerGetItemsIn($elem, $newSet, $excludeTypes);
                    }
                } else {
                    $this->innerGetItemsIn($argVal, $newSet, $excludeTypes);
                }
                return $newSet;
            }

            // Built-in getObjectsType( container, type ) and getObjectsSubtype( container, subtype )
            if (strcasecmp($fn, 'getObjectsType') === 0 || strcasecmp($fn, 'getObjectsSubtype') === 0) {
                $isSubtype = (strcasecmp($fn, 'getObjectsSubtype') === 0);
                $args = $this->parseArguments($argStr);
                $targetExpr = $args[0] ?? '';
                $typeFilter = isset($args[1]) ? (string)$this->evalValue($args[1]) : '';
                if ($typeFilter === '') {
                    return [];
                }

                $contVal = $this->evalValue($targetExpr);
                if (!is_array($contVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $contVal = $arr;
                    }
                }

                return $this->funGetObjectsType($contVal, $typeFilter, $isSubtype);
            }

            // Built-in containsType( container, type [, recursive] )
            if (strcasecmp($fn, 'containsType') === 0) {
                $args = $this->parseArguments($argStr);
                $targetExpr = $args[0] ?? '';
                if ($targetExpr === '' || !isset($args[1])) {
                    return false;
                }
                $typeVal = $this->evalValue($args[1]);
                $typeFilter = ($typeVal === null || is_bool($typeVal)) ? '' : (string)$typeVal;
                if ($typeFilter === '') {
                    return false;
                }

                $contVal = $this->evalValue($targetExpr);
                if (!is_array($contVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $contVal = $arr;
                    }
                }

                $recursive = false;
                if (isset($args[2])) {
                    $recVal = $this->evalValue($args[2]);
                    if (is_bool($recVal)) {
                        $recursive = $recVal;
                    } elseif (is_numeric($recVal)) {
                        $recursive = ((float)$recVal !== 0.0);
                    } elseif (is_string($recVal)) {
                        $u = strtoupper(trim($recVal));
                        $recursive = ($u !== '' && $u !== 'FALSE' && $u !== '0');
                    } else {
                        $recursive = (bool)$recVal;
                    }
                }

                return $this->funContainsType($contVal, $typeFilter, $recursive);
            }

            // Built-in getContainedType( container, type )
            if (strcasecmp($fn, 'getContainedType') === 0) {
                $args = $this->parseArguments($argStr);
                $targetExpr = $args[0] ?? '';
                if ($targetExpr === '' || !isset($args[1])) {
                    return null;
                }
                $typeVal = $this->evalValue($args[1]);
                $typeFilter = ($typeVal === null || is_bool($typeVal)) ? '' : (string)$typeVal;
                if ($typeFilter === '') {
                    return null;
                }

                $contVal = $this->evalValue($targetExpr);
                if (!is_array($contVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $contVal = $arr;
                    }
                }

                return $this->funGetContainedType($contVal, $typeFilter);
            }

            // Built-in getCharactersByName( container, name )
            if (strcasecmp($fn, 'getCharactersByName') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $args = $this->parseArguments($argStr);
                $targetExpr = $args[0] ?? '';
                if ($targetExpr === '' || !isset($args[1])) {
                    return [];
                }
                $nameVal = $this->evalValue($args[1]);
                $nameStr = ($nameVal === null || is_bool($nameVal)) ? '' : (string)$nameVal;
                if ($nameStr === '') {
                    return [];
                }

                $contVal = $this->evalValue($targetExpr);
                if (!is_array($contVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $contVal = $arr;
                    }
                }

                $lowerName = function_exists('mb_strtolower')
                    ? mb_strtolower($nameStr, 'UTF-8')
                    : strtolower($nameStr);

                $newSet = [];
                $this->innerGetCharactersByName($contVal, $lowerName, $newSet);
                return $newSet;
            }

            // Built-in getCharactersIn( object_or_collection )
            if (strcasecmp($fn, 'getCharactersIn') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $argVal = $this->evalValue($targetExpr);
                if (!is_array($argVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $argVal = $arr;
                    }
                }
                $newSet = [];
                if (is_array($argVal)) {
                    foreach ($argVal as $elem) {
                        $this->innerGetCharactersIn($elem, $newSet);
                    }
                } else {
                    $this->innerGetCharactersIn($argVal, $newSet);
                }
                return $newSet;
            }

            // Built-in getPlayersIn( object_or_collection )
            if (strcasecmp($fn, 'getPlayersIn') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $argVal = $this->evalValue($targetExpr);
                if (!is_array($argVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $argVal = $arr;
                    }
                }
                $newSet = [];
                if (is_array($argVal)) {
                    foreach ($argVal as $elem) {
                        $this->innerGetPlayersIn($elem, $newSet);
                    }
                } else {
                    $this->innerGetPlayersIn($argVal, $newSet);
                }
                return $newSet;
            }

            // Built-in getLinksFrom( rooms )
            if (strcasecmp($fn, 'getLinksFrom') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $argVal = $this->evalValue($targetExpr);
                if (!is_array($argVal)) {
                    $arr = $this->getVariable($targetExpr);
                    if (is_array($arr)) {
                        $argVal = $arr;
                    }
                }
                $newSet = [];
                if (is_array($argVal)) {
                    foreach ($argVal as $elem) {
                        $this->innerGetLinksFrom($elem, $newSet);
                    }
                } else {
                    $this->innerGetLinksFrom($argVal, $newSet);
                }
                return $newSet;
            }

            // Built-in getObject( id )
            if (strcasecmp($fn, 'getObject') === 0) {
                if ($argStr === '') {
                    return null;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $argVal = $this->evalValue($targetExpr);
                if (is_object($argVal) && ($argVal instanceof DimxObject || $argVal instanceof AdvObject)) {
                    return $argVal;
                }
                if (is_string($argVal)) {
                    $id = trim($argVal);
                    if ($id === '') {
                        return null;
                    }
                    $obj = $this->resolveObject($id);
                    if ($obj === null && $this->world !== null) {
                        $obj = $this->world->getObjectExt($id);
                    }
                    return $obj;
                }
                return null;
            }

            // Built-in getPlayerProperties( user_name )
            if (strcasecmp($fn, 'getPlayerProperties') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $targetVal = $this->evalValue($targetExpr);
                if ($targetVal instanceof Player || $targetVal instanceof Character) {
                    return $targetVal->properties;
                }
                $uname = trim((string)$targetVal);
                $props = [];
                if ($this->world !== null && $uname !== '') {
                    $player = $this->world->getPlayer($uname);
                    if ($player instanceof Player) {
                        return $player->properties;
                    }
                    $pm = $this->world->persistence ?? GameEngine::$activeInstance?->pm;
                    if ($pm !== null) {
                        $pAccount = $pm->getPlayerAccount($this->world->id, $uname);
                        if ($pAccount !== null) {
                            $dummyPlayer = new Player($this->world, $uname, $pAccount['name'] ?? $uname);
                            $dummyPlayer->numericId = $pAccount['id'] ?? null;
                            if ($pm->loadPlayerProfile($this->world, $dummyPlayer, false)) {
                                return $dummyPlayer->properties;
                            }
                        }
                    }
                    $setting = (string)$this->world->getSetting($uname . '_properties', '');
                    if ($setting !== '') {
                        if (str_starts_with($setting, '{')) {
                            $json = json_decode($setting, true);
                            if (is_array($json)) {
                                return $json;
                            }
                        }
                        $pairs = explode(',', $setting);
                        foreach ($pairs as $pair) {
                            $kv = explode('=', $pair, 2);
                            if (count($kv) === 2) {
                                $props[trim($kv[0])] = trim($kv[1]);
                            }
                        }
                        return $props;
                    }
                }
                return $props;
            }

            // Built-in getRooms( [setExclusions] )
            if (strcasecmp($fn, 'getRooms') === 0) {
                $exclusions = [];
                if ($argStr !== '') {
                    $rawArgs = $this->parseArguments($argStr);
                    if (isset($rawArgs[0]) && trim($rawArgs[0]) !== '') {
                        $exclVal = $this->evalValue($rawArgs[0]);
                        if (!is_array($exclVal)) {
                            $arr = $this->getVariable($rawArgs[0]);
                            if (is_array($arr)) {
                                $exclVal = $arr;
                            }
                        }
                        if (is_array($exclVal)) {
                            foreach ($exclVal as $k => $item) {
                                if ($item instanceof Room) {
                                    $exclusions[$item->id] = true;
                                } elseif (is_string($k) && !is_numeric($k)) {
                                    $exclusions[$k] = true;
                                } elseif (is_string($item)) {
                                    $exclusions[$item] = true;
                                }
                            }
                        } elseif (is_string($exclVal) && trim($exclVal) !== '') {
                            foreach (explode(',', $exclVal) as $exId) {
                                $exId = trim($exId);
                                if ($exId !== '') {
                                    $exclusions[$exId] = true;
                                }
                            }
                        } elseif ($exclVal instanceof Room) {
                            $exclusions[$exclVal->id] = true;
                        }
                    }
                }
                $rooms = [];
                if ($this->world !== null) {
                    foreach ($this->world->rooms as $id => $room) {
                        if (!isset($exclusions[$id])) {
                            $rooms[$id] = $room;
                        }
                    }
                }
                return $rooms;
            }

            // Built-in getRoomsFrom( room )
            if (strcasecmp($fn, 'getRoomsFrom') === 0) {
                if ($argStr === '') {
                    return [];
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $roomObj = $this->evalValue($targetExpr);
                if (is_string($roomObj)) {
                    $roomObj = $this->resolveObject($roomObj) ?? ($this->world?->getObjectExt($roomObj));
                }
                $resRooms = [];
                if ($roomObj instanceof Room || (is_object($roomObj) && method_exists($roomObj, 'isaRoom') && $roomObj->isaRoom())) {
                    $ways = method_exists($roomObj, 'getLinks') ? $roomObj->getLinks() : ($roomObj->ways ?? []);
                    foreach ($ways as $w) {
                        if ($w instanceof Link) {
                            if ($w->isOpen()) {
                                $targetRoom = $w->getTarget($roomObj->id);
                                if ($targetRoom instanceof Room) {
                                    $resRooms[$targetRoom->id] = $targetRoom;
                                }
                            }
                        }
                    }
                }
                return $resRooms;
            }

            // Built-in IsCharacter( object )
            if (strcasecmp($fn, 'IsCharacter') === 0) {
                if ($argStr === '') {
                    return 0;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalValue($targetExpr);
                if (is_string($val)) {
                    $val = $this->resolveObject($val) ?? ($this->world?->getObjectExt($val));
                }
                if ($val instanceof Character || (is_object($val) && method_exists($val, 'isaCharacter') && $val->isaCharacter())) {
                    return 1;
                }
                return 0;
            }

            // Built-in IsPlayer( object )
            if (strcasecmp($fn, 'IsPlayer') === 0) {
                if ($argStr === '') {
                    return 0;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalValue($targetExpr);
                if (is_string($val)) {
                    $val = $this->resolveObject($val) ?? ($this->world?->getObjectExt($val));
                }
                if ($val instanceof Player || (is_object($val) && method_exists($val, 'isPlayer') && $val->isPlayer())) {
                    return 1;
                }
                return 0;
            }

            // Built-in IsRoom( object )
            if (strcasecmp($fn, 'IsRoom') === 0) {
                if ($argStr === '') {
                    return 0;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalValue($targetExpr);
                if (is_string($val)) {
                    $val = $this->resolveObject($val) ?? ($this->world?->getObjectExt($val));
                }
                if ($val instanceof Room || (is_object($val) && method_exists($val, 'isaRoom') && $val->isaRoom())) {
                    return 1;
                }
                return 0;
            }

            // Built-in IsItem( object )
            if (strcasecmp($fn, 'IsItem') === 0) {
                if ($argStr === '') {
                    return 0;
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalValue($targetExpr);
                if (is_string($val)) {
                    $val = $this->resolveObject($val) ?? ($this->world?->getObjectExt($val));
                }
                if ($val instanceof Item || (is_object($val) && method_exists($val, 'isanItem') && $val->isanItem())) {
                    return 1;
                }
                return 0;
            }

            // Built-in MainType( object )
            if (strcasecmp($fn, 'MainType') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = $this->evalValue($targetExpr);
                if (is_string($val)) {
                    $val = $this->resolveObject($val) ?? ($this->world?->getObjectExt($val));
                }
                if ($val instanceof DimxObject) {
                    $typeVal = (string)($val->getProperty('type') ?? (property_exists($val, 'type') ? $val->type : ''));
                    if ($typeVal !== '') {
                        $dotPos = strpos($typeVal, '.');
                        if ($dotPos !== false) {
                            return substr($typeVal, 0, $dotPos);
                        }
                        return $typeVal;
                    }
                    if ($val instanceof Room || (method_exists($val, 'isaRoom') && $val->isaRoom())) {
                        return 'room';
                    }
                    if ($val instanceof Player || (method_exists($val, 'isPlayer') && $val->isPlayer())) {
                        return 'player';
                    }
                    if ($val instanceof Character || (method_exists($val, 'isaCharacter') && $val->isaCharacter())) {
                        return 'character';
                    }
                    if ($val instanceof Item || (method_exists($val, 'isanItem') && $val->isanItem())) {
                        return 'item';
                    }
                    if ($val instanceof Link || (method_exists($val, 'isLink') && $val->isLink())) {
                        return 'link';
                    }
                    if ($val instanceof World) {
                        return 'world';
                    }
                }
                return '';
            }

            // Built-in ExistScript( scriptID )
            if (strcasecmp($fn, 'ExistScript') === 0) {
                if ($argStr === '') {
                    return 0;
                }
                $rawArgs = $this->parseArguments($argStr);
                $scriptId = trim((string)$this->evalValue($rawArgs[0] ?? $argStr));
                if ($this->world !== null && $scriptId !== '') {
                    $ev = $this->world->getEvent($scriptId);
                    if ($ev !== null) {
                        return 1;
                    }
                }
                return 0;
            }

            // Built-in getTime( format )
            if (strcasecmp($fn, 'getTime') === 0) {
                $rawArgs = $this->parseArguments($argStr);
                $formatStr = isset($rawArgs[0]) ? (string)$this->evalValue($rawArgs[0]) : '';
                $phpFormat = $this->convertJavaDateFormatToPhp($formatStr);
                return date($phpFormat);
            }

            // Built-in HttpFetch( url )
            if (strcasecmp($fn, 'HttpFetch') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $url = trim((string)$this->evalValue($rawArgs[0] ?? $argStr));
                if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
                    $this->displayError("HttpFetch: Must specify an http:// or https:// URL");
                    return '';
                }
                try {
                    if (function_exists('curl_init')) {
                        $ch = curl_init($url);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        $response = curl_exec($ch);
                        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);
                        if ($response === false || $httpCode >= 400) {
                            return ($httpCode === 404) ? '404 Not Found exception' : '';
                        }
                        return str_replace(["\r\n", "\r"], "\n", (string)$response);
                    } else {
                        $ctx = stream_context_create([
                            'http' => ['timeout' => 5, 'ignore_errors' => true],
                            'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false]
                        ]);
                        $res = @file_get_contents($url, false, $ctx);
                        return ($res !== false) ? str_replace(["\r\n", "\r"], "\n", (string)$res) : '';
                    }
                } catch (\Throwable $e) {
                    return $e->getMessage();
                }
            }

            // Built-in Urlencode( string )
            if (strcasecmp($fn, 'Urlencode') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $targetExpr = $rawArgs[0] ?? $argStr;
                $val = (string)$this->evalValue($targetExpr);
                if ($val === '') {
                    return '';
                }
                return urlencode($val);
            }

            // Built-in PanelHtml( panel )
            if (strcasecmp($fn, 'PanelHtml') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $panelArg = $this->evalValue($rawArgs[0] ?? $argStr);
                $panelObj = null;
                if ($panelArg instanceof Panel) {
                    $panelObj = $panelArg;
                } elseif (is_string($panelArg) && $this->world !== null) {
                    $panelObj = $this->world->getPanel($panelArg);
                }
                if ($panelObj instanceof Panel) {
                    $skin = ($this->agent instanceof Character && $this->agent->skin !== null)
                        ? $this->agent->skin
                        : ($this->world?->defaultSkin ?? $this->world?->skins['default'] ?? null);
                    if ($skin === null && $this->world !== null && !empty($this->world->skins)) {
                        $skin = reset($this->world->skins) ?: null;
                    }
                    return $panelObj->toHtml($skin, $this->world, $this->owner, $this->agent, $this->target, true);
                }
                return '';
            }

            // Built-in getSetting( key [, default] )
            if (strcasecmp($fn, 'getSetting') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $key = trim((string)$this->evalValue($rawArgs[0] ?? ''));
                $default = isset($rawArgs[1]) ? $this->evalValue($rawArgs[1]) : '';
                if ($this->world !== null && $key !== '') {
                    return $this->world->getSetting($key, $default);
                }
                return $default;
            }

            // Built-in gameInfo( variable )
            if (strcasecmp($fn, 'gameInfo') === 0) {
                if ($argStr === '') {
                    return '';
                }
                $rawArgs = $this->parseArguments($argStr);
                $varName = strtolower(trim((string)$this->evalValue($rawArgs[0] ?? '')));
                if ($this->world !== null) {
                    if ($varName === 'site') {
                        return (string)($this->world->site ?? $this->world->getProperty('site') ?? '');
                    }
                    if ($varName === 'imagesfolder') {
                        if (!empty($this->world->imagesFolder)) {
                            return (string)$this->world->imagesFolder;
                        }
                        return (string)($this->world->imagesFolderPublic ?? $this->world->imagesFolderLocal ?? '');
                    }
                    if ($varName === 'navigator') {
                        return $this->world->getNavigatorUrl();
                    }
                    if ($varName === 'version') {
                        return (string)($this->world->getProperty('version') ?? GameEngine::getEngineVersion());
                    }
                    if ($varName === 'worldname') {
                        return (string)$this->world->name;
                    }
                    if ($varName === 'playercount') {
                        return count($this->world->players);
                    }
                }
                return '';
            }

            // Check if $fn is an array / set
            $arr = $this->getVariable($fn);
            if (is_array($arr)) {
                $evalKey = $this->evalValue($argStr);
                return $this->lookupArrayValue($arr, $evalKey);
            }

            // Check if $fn is a custom script Function/Sub in world events
            if ($this->world !== null) {
                $ev = $this->world->getEvent($fn);
                if ($ev !== null) {
                    $rawArgs = ($argStr !== '') ? $this->parseArguments($argStr) : [];
                    $evalArgs = [];
                    foreach ($rawArgs as $a) {
                        $evalArgs[] = $this->evalValue($a);
                    }
                    return $ev->fire($this->owner, $this->agent, $this->target, $evalArgs, null, $this->world);
                }
            }

            // Unknown function or array error: throw exception so it is NOT treated as a literal
            throw new \RuntimeException("Unknown Function or Array: {$fn}");
        }
    }

    /**
     * Resolve an evaluated target expression to a ManageableObject (if possible).
     */
    private function resolveTargetObject(mixed $target): ?ManageableObject
    {
        if ($target instanceof ManageableObject) {
            return $target;
        }
        if (is_string($target) && $target !== '' && $this->world !== null) {
            return $this->world->getObjectExt($target);
        }
        return null;
    }

    /**
     * Evaluate member property access: target.prop
     */
    public function evalMemberProperty(mixed $target, string $prop): mixed
    {
        $obj = $this->resolveTargetObject($target);
        if ($obj === null) {
            return null;
        }
        if (strcasecmp($prop, 'image') === 0 && property_exists($obj, 'images')) {
            $img = method_exists($obj, 'getImageForFacing')
                ? $obj->getImageForFacing($obj->facing ?? 'N')
                : ($obj->images['N'] ?? reset($obj->images) ?: null);
            if ($img instanceof Image) {
                return $img;
            }
            if (property_exists($obj, 'image') && $obj->image instanceof Image) {
                return $obj->image;
            }
            return null;
        }
        return $obj->getProperty($prop);
    }

    /**
     * Evaluate member method call or indexed property access: target.prop(argStr)
     */
    public function evalMemberCall(mixed $target, string $prop, string $argStr): mixed
    {
        $obj = $this->resolveTargetObject($target);
        if ($obj === null) {
            return null;
        }
        $keyExpr = trim($argStr);

        if ($obj instanceof Image && strcasecmp($prop, 'html') === 0) {
            $mArgs = ($keyExpr !== '') ? $this->parseArguments($keyExpr) : [];
            $title = isset($mArgs[0]) ? self::formatValue($this->evalValue($mArgs[0])) : null;
            $playerArg = null;
            if (isset($mArgs[1])) {
                $pVal = $this->evalValue($mArgs[1]);
                if ($pVal instanceof Player) {
                    $playerArg = $pVal;
                } elseif (is_string($pVal) && $pVal !== '') {
                    $pObj = $this->world?->getObjectExt($pVal);
                    if ($pObj instanceof Player) {
                        $playerArg = $pObj;
                    }
                }
            }
            return $obj->html($title, $playerArg, $this->world?->imagesFolder);
        }

        if (strcasecmp($prop, 'getProperty') === 0) {
            $propKey = (string)$this->evalValue($keyExpr);
            return $obj->getProperty($propKey);
        }

        if (strcasecmp($prop, 'setProperty') === 0) {
            $mArgs = $this->parseArguments($keyExpr);
            if (count($mArgs) >= 2) {
                $propKey = (string)$this->evalValue($mArgs[0]);
                $propNewVal = $this->evalValue($mArgs[1]);
                $obj->setProperty($propKey, $propNewVal);
                return $propNewVal;
            }
            return null;
        }

        $evalKey = $this->evalValue($keyExpr);
        if (strcasecmp($prop, 'image') === 0 && property_exists($obj, 'images') && is_array($obj->images)) {
            $facingKey = (string)$evalKey;
            if (isset($obj->images[$facingKey])) {
                return $obj->images[$facingKey];
            }
            foreach ($obj->images as $k => $v) {
                if (strcasecmp((string)$k, $facingKey) === 0) {
                    return $v;
                }
            }
            return null;
        }

        $propVal = $obj->getProperty($prop);
        if (!is_array($propVal)) {
            return null;
        }
        return $this->lookupArrayValue($propVal, $evalKey);
    }

    /**
     * Evaluate postfix array/set indexing on an arbitrary expression: expr(key)
     */
    public function evalIndexLookup(mixed $target, mixed $key): mixed
    {
        if (!is_array($target)) {
            return null;
        }
        return $this->lookupArrayValue($target, $key);
    }
}
