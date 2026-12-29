<?php
declare(strict_types=1);

namespace Dimx;

/**
 * DxwLoader
 *
 * Parser capable of reading a DimensioneX .DXW file (from a local file path or remote HTTP/HTTPS URL)
 * and constructing an in-memory World instance with rooms, items, vehicles, links, and characters.
 */
class DxwLoader
{
    protected ?string $baseUrl = null;
    protected string $serverType = 'public';
    protected ?string $sourcePath = null;

    public function __construct(?string $baseUrl = null, string $serverType = 'public')
    {
        $this->baseUrl = $baseUrl ? rtrim($baseUrl, '/') : null;
        $st = strtolower(trim($serverType));
        $this->serverType = ($st === 'local') ? 'local' : 'public';
    }

    /**
     * Load and parse a .DXW file into a World object.
     *
     * @param string      $source     File path or HTTP(S) URL
     * @param string|null $serverType Optional override ('public' or 'local')
     * @return World
     * @throws \RuntimeException
     */
    public function load(string $source, ?string $serverType = null): World
    {
        $content = $this->fetchContent($source);
        return $this->parse($content, $source, $serverType);
    }

    /**
     * Fetch content from local file or URL.
     */
    protected function fetchContent(string $source): string
    {
        if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 15,
                    'user_agent' => 'DimensioneX-PHP-Loader/1.0',
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ]
            ]);
            $data = @file_get_contents($source, false, $context);
            if ($data === false) {
                throw new \RuntimeException("Unable to fetch DXW file from URL: {$source}");
            }
            return $data;
        }

        if (!file_exists($source)) {
            throw new \RuntimeException("DXW file not found: {$source}");
        }

        $data = @file_get_contents($source);
        if ($data === false) {
            throw new \RuntimeException("Unable to read local DXW file: {$source}");
        }
        return $data;
    }

    /**
     * Resolve an included file path or URL relative to the parent source path/URL.
     */
    protected function resolveIncludePath(string $includeFile, string $parentSource): string
    {
        $includeFile = trim($includeFile, " \t\n\r\0\x0B\"'");
        if (str_starts_with($includeFile, 'http://') || str_starts_with($includeFile, 'https://')) {
            return $includeFile;
        }
        if ($parentSource !== '') {
            if (str_starts_with($parentSource, 'http://') || str_starts_with($parentSource, 'https://')) {
                $lastSlash = strrpos($parentSource, '/');
                if ($lastSlash !== false && $lastSlash >= 8) {
                    return substr($parentSource, 0, $lastSlash + 1) . ltrim($includeFile, '/');
                }
            } else {
                $dir = dirname($parentSource);
                if ($dir !== '' && $dir !== '.') {
                    return $dir . DIRECTORY_SEPARATOR . $includeFile;
                }
            }
        }
        return $includeFile;
    }

    /**
     * Tokenize a single DXW/DXL source string into clean logical lines with their parallel file/line metadata,
     * recursively expanding any `Include "filename"` directives while preserving each file's independent line count.
     *
     * @param string $rawContent
     * @param string $sourceName
     * @param bool   &$inScripts
     * @param array<int, string> &$cleanLines
     * @param array<int, int>    &$cleanLineNumbers
     * @param array<int, string> &$cleanLineSources
     * @param array<string, bool> $visited
     */
    protected function tokenizeSource(
        string $rawContent,
        string $sourceName,
        bool &$inScripts,
        array &$cleanLines,
        array &$cleanLineNumbers,
        array &$cleanLineSources,
        array $visited = []
    ): void {
        if (!mb_check_encoding($rawContent, 'UTF-8')) {
            $rawContent = mb_convert_encoding($rawContent, 'UTF-8', 'ISO-8859-1, Windows-1252, UTF-8');
        }

        $lines = preg_split('/\r\n|\r|\n/', $rawContent);
        $accum = '';
        $accumStartLine = 1;
        $inQuote = false;
        $inEventBody = false;

        $totalRaw = count($lines);
        for ($li = 0; $li < $totalRaw; $li++) {
            $rawLine = $lines[$li];

            if (!$inQuote) {
                $trimmed = trim($rawLine);
                // Ignore blank lines and lines starting with comment symbol (') outside quotes
                if ($trimmed === '' || str_starts_with($trimmed, "'")) {
                    continue;
                }

                $tokens = preg_split('/\s+/', $trimmed);
                $firstToken = strtoupper($tokens[0] ?? '');
                $secondToken = strtoupper($tokens[1] ?? '');

                if (in_array($firstToken, ['EVENT', 'SUB', 'FUNCTION'], true)) {
                    $inScripts = true;
                    $inEventBody = true;
                } elseif (in_array($firstToken, ['SCRIPTS', 'EVENTS'], true)) {
                    $inScripts = true;
                    $inEventBody = false;
                } elseif (in_array($firstToken, ['END_EVENT', 'END_SUB', 'END_FUNCTION'], true)) {
                    $inEventBody = false;
                } elseif ($firstToken === 'END' && in_array($secondToken, ['EVENT', 'SUB', 'FUNCTION'], true)) {
                    $inEventBody = false;
                } elseif (in_array($firstToken, ['END_SCRIPTS', 'END_EVENTS'], true)) {
                    $inScripts = false;
                    $inEventBody = false;
                } elseif ($firstToken === 'END' && in_array($secondToken, ['EVENTS', 'SCRIPTS', 'WORLD'], true)) {
                    $inScripts = false;
                    $inEventBody = false;
                } elseif (in_array($firstToken, ['ROOMS', 'CHARACTERS', 'ITEMS', 'LINKS', 'SETS', 'GUI', 'WORLD'], true)) {
                    $inScripts = false;
                    $inEventBody = false;
                }

                // Handle Include "filename.dxl" directive (outside an active EVENT/SUB/FUNCTION body)
                if ($firstToken === 'INCLUDE' && !$inEventBody && $accum === '') {
                    $rest = trim(substr($trimmed, strlen($tokens[0])));
                    // Strip inline comment if present outside quotes
                    if (preg_match('/^"([^"]+)"|\'([^\']+)\'|(\S+)/', $rest, $incMatch)) {
                        $incFile = $incMatch[1] ?? ($incMatch[2] ?? ($incMatch[3] ?? ''));
                        if ($incFile !== '') {
                            $resolvedPath = $this->resolveIncludePath($incFile, $sourceName);
                            $normKey = strtolower(str_replace('\\', '/', $resolvedPath));
                            if (!isset($visited[$normKey])) {
                                $visited[$normKey] = true;
                                $incContent = $this->fetchContent($resolvedPath);
                                $this->tokenizeSource(
                                    $incContent,
                                    $resolvedPath,
                                    $inScripts,
                                    $cleanLines,
                                    $cleanLineNumbers,
                                    $cleanLineSources,
                                    $visited
                                );
                            }
                            continue;
                        }
                    }
                }
            }

            // Scan characters of the line.
            // In script lines (EVENT / SUB), an inline comment (') outside quotes ignores the rest of the line.
            // In object definitions (ROOMS, CHARACTERS, ITEMS, LINKS, WORLD, etc.), comment lines start with ',
            // but an apostrophe (') inside a definition (e.g. "The duck's house") is treated as a normal character.
            $len = strlen($rawLine);
            $lineContent = '';
            for ($ci = 0; $ci < $len; $ci++) {
                $ch = $rawLine[$ci];
                if ($ch === '"') {
                    $inQuote = !$inQuote;
                    $lineContent .= $ch;
                } elseif ($ch === "'" && !$inQuote && $inScripts) {
                    // Inline comment in SmallBasic scripts starts here; ignore the rest of this physical line
                    break;
                } else {
                    $lineContent .= $ch;
                }
            }

            if ($accum === '') {
                $accum = $lineContent;
                $accumStartLine = $li + 1;
            } else {
                $accum .= "\n" . $lineContent;
            }

            // An instruction or directive line can span across multiple lines if an unclosed string is open
            if (!$inQuote) {
                $trimmedAccum = trim($accum);
                if ($trimmedAccum !== '') {
                    $cleanLines[] = $trimmedAccum;
                    $cleanLineNumbers[] = $accumStartLine;
                    $cleanLineSources[] = $sourceName;
                }
                $accum = '';
            }
        }

        if ($accum !== '') {
            $trimmedAccum = trim($accum);
            if ($trimmedAccum !== '') {
                $cleanLines[] = $trimmedAccum;
                $cleanLineNumbers[] = $accumStartLine;
                $cleanLineSources[] = $sourceName;
            }
        }
    }

    /**
     * Parse raw DXW string into a World object.
     */
    public function parse(string $rawContent, string $sourceName = '', ?string $serverType = null): World
    {
        $activeServerType = $this->serverType;
        if ($serverType !== null && trim($serverType) !== '') {
            $st = strtolower(trim($serverType));
            if ($st === 'public' || $st === 'local') {
                $activeServerType = $st;
            }
        }

        $cleanLines = [];
        $cleanLineNumbers = [];
        $cleanLineSources = [];
        $inScripts = false;
        $visited = [];
        if ($sourceName !== '') {
            $visited[strtolower(str_replace('\\', '/', $sourceName))] = true;
        }

        $this->tokenizeSource(
            $rawContent,
            $sourceName,
            $inScripts,
            $cleanLines,
            $cleanLineNumbers,
            $cleanLineSources,
            $visited
        );

        $world = new World('world_' . md5($sourceName), 'DimensioneX World');
        $this->sourcePath = $sourceName;
        $imagesFolder = '';
        $currentSection = 'WORLD';

        $total = count($cleanLines);
        $i = 0;

        while ($i < $total) {
            $line = $cleanLines[$i];
            $tokens = preg_split('/\s+/', $line);
            $directive = strtoupper($tokens[0] ?? '');

            if ($directive === 'WORLD') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'END_WORLD') {
                break;
            }

            if ($directive === 'GUI') {
                $currentSection = 'GUI';
                $i++;
                continue;
            }
            if ($directive === 'END_GUI') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'ROOMS') {
                $currentSection = 'ROOMS';
                $i++;
                continue;
            }
            if ($directive === 'END_ROOMS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'LINKS') {
                $currentSection = 'LINKS';
                $i++;
                continue;
            }
            if ($directive === 'END_LINKS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'ITEMS') {
                $currentSection = 'ITEMS';
                $i++;
                continue;
            }
            if ($directive === 'END_ITEMS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'CHARACTERS') {
                $currentSection = 'CHARACTERS';
                if (isset($tokens[1]) && strtoupper($tokens[1]) === 'ATTRLIST') {
                    $attrPos = strpos($line, $tokens[1]);
                    $attrVal = trim(ltrim(substr($line, $attrPos + strlen($tokens[1])), "= \t"));
                    if (!empty($world->charactersDefaultAttrlist)) {
                        $world->charactersDefaultAttrlist .= ',' . $attrVal;
                    } else {
                        $world->charactersDefaultAttrlist = $attrVal;
                    }
                }
                $i++;
                continue;
            }
            if ($directive === 'END_CHARACTERS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'SCRIPTS' || $directive === 'EVENTS') {
                $currentSection = 'SCRIPTS';
                $i++;
                continue;
            }
            if ($directive === 'END_SCRIPTS' || $directive === 'END_EVENTS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            if ($directive === 'SETS') {
                $currentSection = 'SETS';
                $i++;
                continue;
            }
            if ($directive === 'END_SETS') {
                $currentSection = 'WORLD';
                $i++;
                continue;
            }

            // Process Section-Specific Blocks
            switch ($currentSection) {
                case 'WORLD':
                    if ($directive === 'NAME') {
                        $nameVal = trim(substr($line, strlen($tokens[0])));
                        $world->name = $nameVal;
                        $world->setProperty('NAME', $nameVal);
                    } elseif ($directive === 'IMAGESFOLDER') {
                        $imagesFolder = trim(substr($line, strlen($tokens[0])));
                        $world->imagesFolder = $imagesFolder;
                    } elseif ($directive === 'IMAGESFOLDER_PUBLIC') {
                        if ($activeServerType === 'public') {
                            $imagesFolder = trim(substr($line, strlen($tokens[0])));
                            $world->imagesFolder = $imagesFolder;
                        }
                    } elseif ($directive === 'IMAGESFOLDER_LOCAL') {
                        if ($activeServerType === 'local') {
                            $imagesFolder = trim(substr($line, strlen($tokens[0])));
                            $world->imagesFolder = $imagesFolder;
                        }
                    } elseif ($directive === 'BGCOLOR') {
                        $world->bgcolor = trim(substr($line, strlen($tokens[0])));
                    } elseif ($directive === 'VERSION') {
                        $verVal = trim(substr($line, strlen($tokens[0])));
                        $world->version = $verVal;
                        $world->setProperty('VERSION', $verVal);
                    } elseif ($directive === 'AUTHOR') {
                        $authorVal = trim(substr($line, strlen($tokens[0])));
                        $world->author = $authorVal;
                        $world->setProperty('AUTHOR', $authorVal);
                    } elseif ($directive === 'SITE') {
                        $siteVal = trim(substr($line, strlen($tokens[0])));
                        $world->site = $siteVal;
                        $world->setProperty('SITE', $siteVal);
                    } elseif ($directive === 'HELP') {
                        $helpVal = trim(substr($line, strlen($tokens[0])));
                        $world->help = $helpVal;
                        $world->setProperty('HELP', $helpVal);
                    } elseif ($directive === 'LOGOSRC') {
                        $logoVal = $this->resolveImageUrl(trim(substr($line, strlen($tokens[0]))), $imagesFolder);
                        $world->logoSrc = $logoVal;
                        $world->setProperty('LOGOSRC', $logoVal);
                    } elseif ($directive === 'CHARTS') {
                        $chartsVal = trim(substr($line, strlen($tokens[0])));
                        $world->charts = $chartsVal;
                        $world->setProperty('CHARTS', $chartsVal);
                    } elseif ($directive === 'INTERPHONE') {
                        $rawInterphone = strtolower(trim(substr($line, strlen($tokens[0]))));
                        if ($rawInterphone === 'true') {
                            $world->interphone = 1;
                        } elseif ($rawInterphone === 'false') {
                            $world->interphone = 0;
                        } elseif (is_numeric($rawInterphone)) {
                            $world->interphone = max(0, min(2, (int)$rawInterphone));
                        }
                        $world->setProperty('INTERPHONE', $world->interphone);
                    } elseif ($directive === 'EVENT' || $directive === 'SUB' || $directive === 'FUNCTION') {
                        $this->parseScriptBlock($directive, $line, $tokens, $cleanLines, $cleanLineNumbers, $cleanLineSources, $total, $i, $sourceName, $world);
                        break;
                    }
                    $i++;
                    break;

                case 'GUI':
                    if ($directive === 'PANEL') {
                        $panelId = $tokens[1] ?? 'default';
                        $parentPanelId = null;
                        if (isset($tokens[2], $tokens[3], $tokens[4]) && strtoupper($tokens[2]) === 'VERSION' && strtoupper($tokens[3]) === 'OF') {
                            $parentPanelId = $tokens[4];
                        }

                        $panel = new Panel($panelId);

                        // If parent panel is specified, inherit all controls from parent
                        if ($parentPanelId !== null) {
                            $parentPanel = $world->getPanel($parentPanelId);
                            if ($parentPanel !== null) {
                                foreach ($parentPanel->buttons as $btn) {
                                    $panel->addButton(clone $btn);
                                }
                            }
                        }

                        $baseDefault = Panel::createDefaultPanel();

                        $i++;
                        while ($i < $total) {
                            $subLine = $cleanLines[$i];
                            $subTokens = preg_split('/\s+/', $subLine);
                            $subDir = strtoupper($subTokens[0] ?? '');

                            // Exit panel parsing on next PANEL, GUI end, or new section
                            if (in_array($subDir, [
                                'PANEL', 'END_GUI', 'SCREEN', 'SCENE', 'LOGOSRC', 'COMPASS',
                                'MSGLISTSIZE', 'SKINS', 'SHOW', 'HOOKS', 'ROOMS', 'CHARACTERS',
                                'ITEMS', 'LINKS', 'SETS', 'SCRIPTS', 'EVENTS', 'END_WORLD'
                            ], true)) {
                                break;
                            }
                            // MAP with an argument is the GUI-level MAP <filename> directive; bare MAP is a panel control
                            if ($subDir === 'MAP' && isset($subTokens[1]) && trim($subTokens[1]) !== '') {
                                break;
                            }

                            if ($subDir === 'BUTTON' || $subDir === 'CMD') {
                                $isGhost = ($subDir === 'CMD');
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $subLineNo = $cleanLineNumbers[$i] ?? ($i + 1);
                                $subFileShort = basename($cleanLineSources[$i] ?? $sourceName);
                                if (str_contains($rest, ',')) {
                                    // Full definition: BUTTON id, name [, description [, event [, eventModel]]]
                                    $parts = array_map('trim', str_getcsv($rest));
                                    $btnId = $parts[0] ?? '';
                                    $caption = ($parts[1] ?? '') !== '' ? $parts[1] : $btnId;
                                    $tooltip = ($parts[2] ?? '') !== '' ? $parts[2] : $caption;
                                    $event = $parts[3] ?? '';
                                    $eventModel = $parts[4] ?? '';

                                    if (GameEngine::isReservedCommand($btnId)) {
                                        $baseBtn = $baseDefault->getButton($btnId);
                                        if ($baseBtn === null) {
                                            throw new \RuntimeException(
                                                "Command '{$btnId}' is reserved by the game engine and cannot be redefined near line {$subLineNo} in {$subFileShort}"
                                            );
                                        }
                                        if ($event !== '' && strcasecmp($event, $baseBtn->event) !== 0) {
                                            throw new \RuntimeException(
                                                "Command '{$btnId}' is reserved by the game engine and cannot override event '{$baseBtn->event}' near line {$subLineNo} in {$subFileShort}"
                                            );
                                        }
                                        if ($eventModel !== '' && strcasecmp($eventModel, $baseBtn->eventModel) !== 0) {
                                            throw new \RuntimeException(
                                                "Command '{$btnId}' is reserved by the game engine and cannot override event model near line {$subLineNo} in {$subFileShort}"
                                            );
                                        }
                                        $event = $baseBtn->event;
                                        $eventModel = $baseBtn->eventModel;
                                    }

                                    $icon = null;
                                    if (preg_match('/\bICON\s+(\S+)/i', $subLine, $icm)) {
                                        $icon = $this->resolveImageUrl($icm[1], $imagesFolder);
                                    }

                                    $ctrlType = $isGhost ? Ctrl::TYPE_CMD : Ctrl::TYPE_BUTTON;
                                    $lastCtrl = new Ctrl($btnId, $ctrlType, $caption, $tooltip, $event, $icon, $eventModel);
                                    $panel->addButton($lastCtrl);
                                } else {
                                    // Short definition: id only - copy from parent or base default panel
                                    $btnId = trim($subTokens[1] ?? '');
                                    $baseReservedBtn = null;
                                    if (GameEngine::isReservedCommand($btnId)) {
                                        $baseReservedBtn = $baseDefault->getButton($btnId);
                                        if ($baseReservedBtn === null) {
                                            throw new \RuntimeException(
                                                "Command '{$btnId}' is reserved by the game engine and cannot be defined in a panel near line {$subLineNo} in {$subFileShort}"
                                            );
                                        }
                                    }
                                    $srcBtn = ($parentPanelId !== null ? $world->getPanel($parentPanelId)?->getButton($btnId) : null)
                                        ?? $world->getPanel('default')?->getButton($btnId)
                                        ?? $baseDefault->getButton($btnId);

                                    if ($srcBtn !== null) {
                                        $cloned = clone $srcBtn;
                                        $cloned->type = $isGhost ? Ctrl::TYPE_CMD : Ctrl::TYPE_BUTTON;
                                        if ($baseReservedBtn !== null) {
                                            $cloned->event = $baseReservedBtn->event;
                                            $cloned->eventModel = $baseReservedBtn->eventModel;
                                        }
                                        if (preg_match('/\bICON\s+(\S+)/i', $subLine, $icm)) {
                                            $cloned->icon = $icm[1];
                                        }
                                        $lastCtrl = $cloned;
                                        $panel->addButton($cloned);
                                    } else {
                                        $ctrlType = $isGhost ? Ctrl::TYPE_CMD : Ctrl::TYPE_BUTTON;
                                        $lastCtrl = new Ctrl($btnId, $ctrlType, ucfirst($btnId));
                                        $panel->addButton($lastCtrl);
                                    }
                                }
                            } elseif ($subDir === 'ICON') {
                                $iconFile = trim(substr($subLine, strlen($subTokens[0])));
                                if ($iconFile !== '' && isset($lastCtrl) && $lastCtrl instanceof Ctrl) {
                                    $lastCtrl->icon = $iconFile;
                                }
                            } elseif ($subDir === 'IMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if ($rest !== '' && isset($lastCtrl) && $lastCtrl instanceof Ctrl) {
                                    $imgTokens = preg_split('/\s+/', $rest);
                                    $last = end($imgTokens);
                                    $imgW = 0;
                                    $imgH = 0;
                                    foreach ($imgTokens as $tok) {
                                        if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                            $imgW = (int)$dimMatch[1];
                                            $imgH = (int)$dimMatch[2];
                                            break;
                                        }
                                    }
                                    $lastCtrl->image = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                                }
                            } elseif ($subDir === 'DROPDOWN') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $parts = array_map('trim', str_getcsv($rest));
                                $ddId = $parts[0] ?? ('_dd' . count($panel->buttons));
                                $setEx = $parts[1] ?? '';
                                $defEx = $parts[2] ?? '';
                                $model = $parts[3] ?? '';
                                $lastCtrl = new Ctrl($ddId, Ctrl::TYPE_DROPDOWN, $defEx, '', $setEx, null, $model);
                                $lastCtrl->world = $world;
                                $panel->addButton($lastCtrl);
                            } elseif ($subDir === 'TEXTBOX') {
                                $txtId = !empty($subTokens[1]) ? trim($subTokens[1]) : 'txtBox';
                                $lastCtrl = new Ctrl($txtId, Ctrl::TYPE_TEXTBOX, '', 'Enter speech or action...');
                                $panel->addButton($lastCtrl);
                            } elseif ($subDir === 'CR') {
                                $sepId = '_sep' . count($panel->buttons);
                                $lastCtrl = new Ctrl($sepId, Ctrl::TYPE_CR);
                                $panel->addButton($lastCtrl);
                            } elseif ($subDir === 'LABEL') {
                                $labelId = '_lbl' . count($panel->buttons);
                                $caption = trim(substr($subLine, strlen($subTokens[0])));
                                $caption = trim($caption, "\"");
                                $lastCtrl = new Ctrl($labelId, Ctrl::TYPE_LABEL, $caption);
                                $lastCtrl->world = $world;
                                $panel->addButton($lastCtrl);
                            } elseif ($subDir === 'DELETE') {
                                $delId = trim($subTokens[1] ?? '');
                                if ($delId !== '') {
                                    $panel->removeButton($delId);
                                }
                            } elseif ($subDir === 'MAP') {
                                $mapId = '_map' . count($panel->buttons);
                                $lastCtrl = new Ctrl($mapId, Ctrl::TYPE_MAP, 'MAP');
                                $panel->addButton($lastCtrl);
                            }

                            $i++;
                        }

                        $world->addPanel($panel);
                        if (strtolower($panel->id) === 'default') {
                            $world->defaultPanel = $panel;
                        }
                        break;
                    }

                    if ($directive === 'SCREEN') {
                        if (isset($tokens[1]) && strtoupper($tokens[1]) === 'SIZE' && isset($tokens[2])) {
                            if (preg_match('/^(\d+)x(\d+)$/i', $tokens[2], $dimM)) {
                                $world->screenwidth = (int)$dimM[1];
                                $world->screenheight = (int)$dimM[2];
                            }
                        }
                    } elseif ($directive === 'SCENE') {
                        if (isset($tokens[1]) && strtoupper($tokens[1]) === 'SIZE' && isset($tokens[2])) {
                            if (preg_match('/^(\d+)x(\d+)$/i', $tokens[2], $dimM)) {
                                $world->sceneWidth = (int)$dimM[1];
                                $world->sceneHeight = (int)$dimM[2];
                            }
                        } elseif (isset($tokens[1]) && strtoupper($tokens[1]) === 'LOOK' && isset($tokens[2])) {
                            $world->setProperty('sceneLook', strtoupper($tokens[2]));
                        }
                    } elseif ($directive === 'LOGOSRC') {
                        $logoVal = $this->resolveImageUrl(trim(substr($line, strlen($tokens[0]))), $imagesFolder);
                        $world->logoSrc = $logoVal;
                        $world->setProperty('LOGOSRC', $logoVal);
                    } elseif ($directive === 'MAP') {
                        $world->setProperty('map', $this->resolveImageUrl(trim(substr($line, strlen($tokens[0]))), $imagesFolder));
                    } elseif ($directive === 'COMPASS') {
                        $world->setProperty('compass', in_array(strtolower($tokens[1] ?? ''), ['true', '1'], true));
                    } elseif ($directive === 'MSGLISTSIZE') {
                        $valStr = ltrim(trim(substr($line, strlen($tokens[0]))), "= \t");
                        $msgListSize = (int)$valStr;
                        $world->setProperty('msgListSize', $msgListSize > 0 ? $msgListSize : 3);
                    } elseif ($directive === 'SKINS') {
                        $skinsStr = trim(substr($line, strlen($tokens[0])));
                        $world->setProperty('skinslist', $skinsStr);
                        $skinSpecs = array_map('trim', explode(',', $skinsStr));
                        $world->skins = [];
                        $folderResolver = fn(string $skinId): string => $this->resolveSkinFolderUrl($skinId, $imagesFolder);

                        foreach ($skinSpecs as $skSpec) {
                            if ($skSpec === '') continue;

                            // 1. Built-in default skin: has no .dxs file, uses hard-coded media defaults in its resolved SKINFOLDER
                            if (strtolower($skSpec) === 'default') {
                                $defaultFolder = $this->resolveSkinFolderUrl('default', $imagesFolder);
                                $world->skins['default'] = new Skin('default', 'Default', $defaultFolder);
                                continue;
                            }

                            // 2. Direct HTTP/HTTPS .dxs URL (e.g. https://www.dimensionex.net/skins/aqua/aqua_net.dxs)
                            if (str_starts_with($skSpec, 'http://') || str_starts_with($skSpec, 'https://')) {
                                $skinObj = Skin::loadFromDxs($skSpec, null, $folderResolver);
                                if ($skinObj !== null) {
                                    $world->skins[$skinObj->id] = $skinObj;
                                } else {
                                    $urlPath = (string)(parse_url($skSpec, PHP_URL_PATH) ?: $skSpec);
                                    $baseId = preg_replace('/(_net)?\.dxs$/i', '', pathinfo($urlPath, PATHINFO_BASENAME)) ?: 'custom';
                                    $world->skins[$baseId] = new Skin($baseId, ucfirst($baseId), $this->resolveSkinFolderUrl($baseId, $imagesFolder));
                                }
                                continue;
                            }

                            // 3. Local or relative skin filename/id (e.g. aqua.dxs, forest.dxs, aqua_net.dxs, or forest)
                            $fileName = str_ends_with(strtolower($skSpec), '.dxs') ? $skSpec : "{$skSpec}.dxs";
                            $baseId   = preg_replace('/\.dxs$/i', '', $skSpec);
                            $folderId = preg_replace('/_net$/i', '', $baseId) ?: $baseId;
                            $folderUrl = $this->resolveSkinFolderUrl($folderId, $imagesFolder);

                            $dxsLoaded = false;
                            $dir = !empty($this->sourcePath) ? dirname($this->sourcePath) : '';
                            $candidates = [
                                ($dir ? "{$dir}/skins/{$folderId}/{$fileName}" : ''),
                                ($dir ? "{$dir}/skins/{$baseId}/{$fileName}" : ''),
                                ($dir ? "{$dir}/{$fileName}" : ''),
                                dirname(__DIR__, 2) . "/dimx/skins/{$folderId}/{$fileName}",
                                dirname(__DIR__, 2) . "/skins/{$folderId}/{$fileName}",
                                dirname(__DIR__) . "/skins/{$folderId}/{$fileName}",
                                (!empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] . "/dimx/skins/{$folderId}/{$fileName}" : ''),
                                (!empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] . "/skins/{$folderId}/{$fileName}" : ''),
                            ];
                            foreach ($candidates as $candidate) {
                                if (!empty($candidate) && file_exists($candidate)) {
                                    $skinObj = Skin::loadFromDxs($candidate, $folderUrl, $folderResolver);
                                    if ($skinObj !== null) {
                                        $world->skins[$skinObj->id] = $skinObj;
                                        $dxsLoaded = true;
                                        break;
                                    }
                                }
                            }
                            if (!$dxsLoaded && (str_starts_with($folderUrl, 'http://') || str_starts_with($folderUrl, 'https://'))) {
                                $remoteDxs = $folderUrl . $fileName;
                                $skinObj = Skin::loadFromDxs($remoteDxs, $folderUrl, $folderResolver);
                                if ($skinObj !== null) {
                                    $world->skins[$skinObj->id] = $skinObj;
                                    $dxsLoaded = true;
                                }
                            }
                            if (!$dxsLoaded) {
                                $world->skins[$folderId] = new Skin($folderId, ucfirst($folderId), $folderUrl);
                            }
                        }
                        if (!isset($world->skins['default'])) {
                            $defaultFolder = $this->resolveSkinFolderUrl('default', $imagesFolder);
                            $world->skins['default'] = new Skin('default', 'Default', $defaultFolder);
                        }
                        $world->defaultSkin = $world->skins['default'];
                    } elseif ($directive === 'SHOW' && isset($tokens[1]) && strtoupper($tokens[1]) === 'PROPERTIES') {
                        $world->setProperty('showproperties', trim(substr($line, strlen($tokens[0]) + strlen($tokens[1]) + 1)));
                    } elseif ($directive === 'HOOKS') {
                        $hooksRaw = trim(substr($line, strlen($tokens[0])));
                        $hookLineNo = $cleanLineNumbers[$i] ?? ($i + 1);
                        $hookFileShort = basename($cleanLineSources[$i] ?? $sourceName);
                        foreach (explode(',', $hooksRaw) as $hookPair) {
                            $eqPos = strpos($hookPair, '=');
                            $hookCmd = trim($eqPos !== false ? substr($hookPair, 0, $eqPos) : $hookPair);
                            if ($hookCmd !== '' && GameEngine::isReservedCommand($hookCmd)) {
                                throw new \RuntimeException(
                                    "Command '{$hookCmd}' is reserved by the game engine and cannot be redefined in HOOKS near line {$hookLineNo} in {$hookFileShort}"
                                );
                            }
                        }
                        $world->setProperty('hooks', $hooksRaw);
                    }
                    $i++;
                    break;

                case 'ROOMS':
                    if ($directive === 'ROOM') {
                        $roomId = $tokens[1] ?? 'room_' . count($world->rooms);
                        $room = new Room($world, $roomId, $roomId);
                        $isDefault = false;
                        for ($t = 2; $t < count($tokens); $t++) {
                            if (strtoupper($tokens[$t]) === 'DEFAULT') {
                                $isDefault = true;
                                break;
                            }
                        }
                        $i++;
                        while ($i < $total) {
                            $subLine = $cleanLines[$i];
                            $subTokens = preg_split('/\s+/', $subLine);
                            $subDir = strtoupper($subTokens[0] ?? '');

                            if (in_array($subDir, ['ROOM', 'END_ROOMS', 'ITEMS', 'LINKS', 'CHARACTERS'])) {
                                break;
                            }

                            if ($subDir === 'DEFAULT') {
                                $isDefault = true;
                            } elseif ($subDir === 'NAME') {
                                $room->name = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'DESCRIPTION') {
                                $room->description = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'ATTRLIST') {
                                $room->setAttrList(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'PANEL') {
                                $room->setPanel(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'IMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $imgTokens = preg_split('/\s+/', $rest);
                                $face = 'N';
                                if (!empty($imgTokens) && in_array(strtoupper($imgTokens[0]), ['N', 'S', 'E', 'W', 'U', 'D'], true)) {
                                    $face = strtoupper(array_shift($imgTokens));
                                }
                                $last = end($imgTokens);
                                $imgW = $world->sceneWidth;
                                $imgH = $world->sceneHeight;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $img = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                                if (preg_match('/SHOWAREA\s+(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)/i', $rest, $saMatch)) {
                                    $img->showareaX1 = (int)$saMatch[1];
                                    $img->showareaX2 = (int)$saMatch[2];
                                    $img->showareaY  = (int)$saMatch[3];
                                    $img->baseline   = (int)$saMatch[3];
                                    if ($img->showareaX2 >= 0 && $img->showareaX1 >= 0 && $img->showareaX2 <= $img->showareaX1) {
                                        $img->showareaX2 = -1;
                                    }
                                }
                                $room->setImage($face, $img);
                            }
                            $i++;
                        }
                        if ($isDefault) {
                            $room->setProperty('DEFAULT', 1);
                            $world->startRoom = $room;
                            $world->defaultRoom = $room->id;
                        } elseif ($world->startRoom === null) {
                            $world->startRoom = $room;
                            $world->defaultRoom = $room->id;
                        }
                        $world->addRoom($room);
                    } else {
                        $i++;
                    }
                    break;

                case 'LINKS':
                    if ($directive === 'LINK' || $directive === 'MLINK') {
                        $linkId = $tokens[1] ?? 'link_' . count($world->links);
                        $fromTo = $tokens[2] ?? '';
                        $dir = 'N';
                        $inlineName = '';
                        if (isset($tokens[3])) {
                            if (strtoupper($tokens[3]) === 'NAME') {
                                if (preg_match('/\bNAME\s+(.+)$/i', $line, $nm)) {
                                    $inlineName = trim($nm[1]);
                                }
                            } else {
                                $dir = $tokens[3];
                                if (isset($tokens[4]) && strtoupper($tokens[4]) === 'NAME') {
                                    if (preg_match('/\bNAME\s+(.+)$/i', $line, $nm)) {
                                        $inlineName = trim($nm[1]);
                                    }
                                }
                            }
                        }
                        $isBidir = ($directive === 'LINK');

                        $parts = explode('-', $fromTo);
                        $fromId = $parts[0] ?? '';
                        $toId = $parts[1] ?? '';

                        $fromRoom = $world->getRoom($fromId);
                        $toRoom = $world->getRoom($toId);

                        $link = new Link($world, $inlineName, $linkId, $fromRoom, $toRoom, $isBidir, $dir);
                        $i++;
                        while ($i < $total) {
                            $subLine = $cleanLines[$i];
                            $subTokens = preg_split('/\s+/', $subLine);
                            $subDir = strtoupper($subTokens[0] ?? '');

                            if (in_array($subDir, ['LINK', 'MLINK', 'END_LINKS', 'ITEMS', 'ROOMS', 'CHARACTERS'])) {
                                break;
                            }

                            if ($subDir === 'NAME') {
                                $link->name = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'DESCRIPTION') {
                                $link->description = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'ATTRLIST') {
                                $link->setAttrList(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'ICON') {
                                $link->icon = $this->resolveImageUrl(trim(substr($subLine, strlen($subTokens[0]))), $imagesFolder);
                            } elseif ($subDir === 'IMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $imgTokens = preg_split('/\s+/', $rest);
                                $last = end($imgTokens);
                                $imgW = 0;
                                $imgH = 0;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $link->images['N'] = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                                $link->image = $link->images['N'];
                            } elseif ($subDir === 'SHOW') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if (preg_match('/^(ICON|ONSCREEN|OFFSCREEN)?\s*(-?\d+)\s*,\s*(-?\d+)/i', $rest, $m)) {
                                    $mode = strtoupper($m[1] ?: 'ONSCREEN');
                                    $link->showmode = ($mode === 'ICON') ? AdvObject::SHOW_ICON : (($mode === 'OFFSCREEN') ? AdvObject::SHOW_OFFSCREEN : AdvObject::SHOW_ONSCREEN);
                                    $link->showX = (int)$m[2];
                                    $link->showY = (int)$m[3];
                                } elseif (stripos($rest, 'OFFSCREEN') !== false) {
                                    $link->showmode = AdvObject::SHOW_OFFSCREEN;
                                } elseif (stripos($rest, 'ICON') !== false) {
                                    $link->showmode = AdvObject::SHOW_ICON;
                                    $link->showX = -1;
                                    $link->showY = -1;
                                } elseif (stripos($rest, 'ONSCREEN') !== false) {
                                    $link->showmode = AdvObject::SHOW_ONSCREEN;
                                    $link->showX = -1;
                                    $link->showY = -1;
                                }
                                if (preg_match('/FOR\s+([^\s]+)/i', $rest, $forMatch)) {
                                    $link->showFor = trim($forMatch[1]);
                                }
                            }
                            $i++;
                        }
                        $world->addLink($link);
                    } else {
                        $i++;
                    }
                    break;

                case 'ITEMS':
                    if ($directive === 'ITEM' || $directive === 'VEHICLE') {
                        $isVehicle = ($directive === 'VEHICLE');
                        $itemId = $tokens[1] ?? 'item_' . count($world->items);
                        $item = $isVehicle ? new Vehicle($world, $itemId, $itemId) : new Item($world, $itemId, $itemId);
                        $position = '';

                        $i++;
                        while ($i < $total) {
                            $subLine = $cleanLines[$i];
                            $subTokens = preg_split('/\s+/', $subLine);
                            $subDir = strtoupper($subTokens[0] ?? '');

                            if (in_array($subDir, ['ITEM', 'VEHICLE', 'END_ITEMS', 'ROOMS', 'LINKS', 'CHARACTERS'])) {
                                break;
                            }

                            if ($subDir === 'NAME') {
                                $item->name = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'DESCRIPTION') {
                                $item->description = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'POSITION') {
                                $position = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'TYPE') {
                                $item->type = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'ATTRLIST') {
                                $item->setAttrList(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'CAPACITY') {
                                $item->capacity = (int)trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'VOLUME') {
                                $item->volume = (int)trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'PANEL') {
                                $item->setPanel(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'ICON') {
                                $item->icon = $this->resolveImageUrl(trim(substr($subLine, strlen($subTokens[0]))), $imagesFolder);
                            } elseif ($subDir === 'INNER' || $subDir === 'INNERIMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if (stripos($rest, 'IMAGE') === 0) {
                                    $rest = trim(substr($rest, 5));
                                }
                                $imgTokens = preg_split('/\s+/', $rest);
                                $last = end($imgTokens);
                                $imgW = 0;
                                $imgH = 0;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $item->innerImage = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                            } elseif ($subDir === 'ZOOMIMAGE' || $subDir === 'ZOOM') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if (stripos($rest, 'IMAGE') === 0) {
                                    $rest = trim(substr($rest, 5));
                                }
                                $imgTokens = preg_split('/\s+/', $rest);
                                $last = end($imgTokens);
                                $imgW = 0;
                                $imgH = 0;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $item->zoomImage = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                            } elseif ($subDir === 'IMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $imgTokens = preg_split('/\s+/', $rest);
                                $last = end($imgTokens);
                                $imgW = 0;
                                $imgH = 0;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $item->images['N'] = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                            } elseif ($subDir === 'SHOW') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if (preg_match('/^(ICON|ONSCREEN|OFFSCREEN)?\s*(-?\d+)\s*,\s*(-?\d+)/i', $rest, $m)) {
                                    $mode = strtoupper($m[1] ?: 'ONSCREEN');
                                    $item->showmode = ($mode === 'ICON') ? AdvObject::SHOW_ICON : (($mode === 'OFFSCREEN') ? AdvObject::SHOW_OFFSCREEN : AdvObject::SHOW_ONSCREEN);
                                    $item->showX = (int)$m[2];
                                    $item->showY = (int)$m[3];
                                } elseif (stripos($rest, 'OFFSCREEN') !== false) {
                                    $item->showmode = AdvObject::SHOW_OFFSCREEN;
                                } elseif (stripos($rest, 'ICON') !== false) {
                                    $item->showmode = AdvObject::SHOW_ICON;
                                    $item->showX = -1;
                                    $item->showY = -1;
                                } elseif (stripos($rest, 'ONSCREEN') !== false) {
                                    $item->showmode = AdvObject::SHOW_ONSCREEN;
                                    $item->showX = -1;
                                    $item->showY = -1;
                                }
                                if (preg_match('/FOR\s+([^\s]+)/i', $rest, $forMatch)) {
                                    $item->showFor = trim($forMatch[1]);
                                }
                            }
                            $i++;
                        }

                        $world->addItem($item);

                        // Position item in room or container if specified
                        if (!empty($position)) {
                            $item->defContainer = $position;
                            $target = $world->getRoom($position) ?? $world->contents[$position] ?? null;
                            if ($target instanceof AdvObject) {
                                $item->move($target, false);
                            }
                        }
                    } else {
                        $i++;
                    }
                    break;

                case 'CHARACTERS':
                    if ($directive === 'ATTRLIST') {
                        $attrVal = trim(ltrim(substr($line, strlen($tokens[0])), "= \t"));
                        if (!empty($world->charactersDefaultAttrlist)) {
                            $world->charactersDefaultAttrlist .= ',' . $attrVal;
                        } else {
                            $world->charactersDefaultAttrlist = $attrVal;
                        }
                        $i++;
                        break;
                    }
                    if ($directive === 'CHARACTER') {
                        $charId = $tokens[1] ?? 'char_' . count($world->characters);
                        $isDefault = in_array('DEFAULT', array_map('strtoupper', array_slice($tokens, 2)));
                        $char = new Character($world, $charId, $charId);
                        if (!empty($world->charactersDefaultAttrlist)) {
                            $char->setAttrList($world->charactersDefaultAttrlist);
                        }
                        $position = '';

                        $i++;
                        while ($i < $total) {
                            $subLine = $cleanLines[$i];
                            $subTokens = preg_split('/\s+/', $subLine);
                            $subDir = strtoupper($subTokens[0] ?? '');

                            if (in_array($subDir, ['CHARACTER', 'END_CHARACTERS', 'ITEMS', 'ROOMS', 'LINKS'])) {
                                break;
                            }

                            if ($subDir === 'NAME') {
                                $char->name = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'DESCRIPTION') {
                                $char->description = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'POSITION') {
                                $position = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'ACCEPTS') {
                                $char->accepts = trim(substr($subLine, strlen($subTokens[0])));
                            } elseif ($subDir === 'ATTRLIST') {
                                $char->setAttrList(trim(substr($subLine, strlen($subTokens[0]))));
                            } elseif ($subDir === 'ICON') {
                                $char->icon = $this->resolveImageUrl(trim(substr($subLine, strlen($subTokens[0]))), $imagesFolder);
                            } elseif ($subDir === 'IMAGE') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                $imgTokens = preg_split('/\s+/', $rest);
                                $last = end($imgTokens);
                                $imgW = 0;
                                $imgH = 0;
                                foreach ($imgTokens as $tok) {
                                    if (preg_match('/^(\d+)x(\d+)$/i', $tok, $dimMatch)) {
                                        $imgW = (int)$dimMatch[1];
                                        $imgH = (int)$dimMatch[2];
                                        break;
                                    }
                                }
                                $char->images['N'] = new Image($this->resolveImageUrl($last, $imagesFolder), $imgW, $imgH);
                            } elseif ($subDir === 'SHOW') {
                                $rest = trim(substr($subLine, strlen($subTokens[0])));
                                if (preg_match('/^(ICON|ONSCREEN|OFFSCREEN)?\s*(-?\d+)\s*,\s*(-?\d+)/i', $rest, $m)) {
                                    $mode = strtoupper($m[1] ?: 'ONSCREEN');
                                    $char->showmode = ($mode === 'ICON') ? AdvObject::SHOW_ICON : (($mode === 'OFFSCREEN') ? AdvObject::SHOW_OFFSCREEN : AdvObject::SHOW_ONSCREEN);
                                    $char->showX = (int)$m[2];
                                    $char->showY = (int)$m[3];
                                } elseif (stripos($rest, 'OFFSCREEN') !== false) {
                                    $char->showmode = AdvObject::SHOW_OFFSCREEN;
                                } elseif (stripos($rest, 'ICON') !== false) {
                                    $char->showmode = AdvObject::SHOW_ICON;
                                    $char->showX = -1;
                                    $char->showY = -1;
                                } elseif (stripos($rest, 'ONSCREEN') !== false) {
                                    $char->showmode = AdvObject::SHOW_ONSCREEN;
                                    $char->showX = -1;
                                    $char->showY = -1;
                                }
                                if (preg_match('/FOR\s+([^\s]+)/i', $rest, $forMatch)) {
                                    $char->showFor = trim($forMatch[1]);
                                }
                            }
                            $i++;
                        }

                        $world->addCharacter($char);
                        if ($isDefault) {
                            $world->defaultCharacter = $char;
                        }

                        if (!empty($position)) {
                            $char->defContainer = $position;
                            $room = $world->getRoom($position);
                            if ($room !== null) {
                                $char->move($room);
                            }
                        }
                    } else {
                        $i++;
                    }
                    break;

                case 'SETS':
                    if ($directive === 'SET' || $directive === 'ARRAY') {
                        $setId = $tokens[1] ?? '';
                        if ($setId !== '') {
                            $rest = trim(substr($line, strlen($tokens[0]) + strlen($tokens[1]) + 1));
                            $parts = array_map('trim', explode(',', $rest));
                            $setArray = [];
                            $idx = 1;
                            foreach ($parts as $p) {
                                if ($p === '') continue;
                                if (str_contains($p, '=')) {
                                    [$k, $v] = explode('=', $p, 2);
                                    $k = trim($k);
                                    $v = trim($v);
                                    if (is_numeric($v)) {
                                        $v = str_contains($v, '.') ? (float)$v : (int)$v;
                                    }
                                    $setArray[$k] = $v;
                                } else {
                                    if ($directive === 'ARRAY') {
                                        $setArray[$idx++] = $p;
                                    } else {
                                        $obj = $world->getObjectExt($p);
                                        $setArray[$p] = $obj ?? $p;
                                    }
                                }
                            }
                            $world->sets[$setId] = $setArray;
                            $world->setProperty($setId, $setArray);
                        }
                    }
                    $i++;
                    break;

                case 'SCRIPTS':
                    if ($directive === 'EVENT' || $directive === 'SUB' || $directive === 'FUNCTION') {
                        $this->parseScriptBlock($directive, $line, $tokens, $cleanLines, $cleanLineNumbers, $cleanLineSources, $total, $i, $sourceName, $world);
                    } else {
                        $i++;
                    }
                    break;

                default:
                    $i++;
                    break;
            }
        }

        // Resolve initial positioning for all items and characters (including rndSet expressions)
        foreach ($world->items as $itm) {
            if ($itm->container === null && !empty($itm->defContainer)) {
                $itm->reset();
            }
        }
        foreach ($world->characters as $chr) {
            if ($chr->container === null && !empty($chr->defContainer)) {
                $chr->reset();
            }
        }

        if ($world->defaultCharacter === null) {
            $world->getDefaultCharacter();
        }

        // Ensure default skin has its skin folder properly resolved against IMAGESFOLDER or baseUrl
        $defaultFolder = $this->resolveSkinFolderUrl('default', $imagesFolder);
        if (!isset($world->skins['default'])) {
            $world->skins['default'] = new Skin('default', 'Default', $defaultFolder);
        } elseif (!$world->skins['default']->hasExplicitSkinFolder) {
            $world->skins['default']->setSkinFolder($defaultFolder);
        }
        $world->defaultSkin = $world->skins['default'];

        return $world;
    }

    /**
     * Parses an EVENT, SUB, or FUNCTION block and registers it into the world.
     */
    protected function parseScriptBlock(
        string $directive,
        string $line,
        array $tokens,
        array $cleanLines,
        array $cleanLineNumbers,
        array $cleanLineSources,
        int $total,
        int &$i,
        string $sourceName,
        World $world
    ): void {
        $blockSourceName = $cleanLineSources[$i] ?? $sourceName;
        $rawSig = trim(substr($line, strlen($tokens[0])));
        $eventQual = $tokens[1] ?? '';
        $formalParams = [];
        if (preg_match('/^([A-Za-z0-9_.]+)(?:\s*\((.*)\))?$/s', $rawSig, $sigMatch)) {
            $eventQual = trim($sigMatch[1]);
            if (isset($sigMatch[2]) && trim($sigMatch[2]) !== '') {
                $formalParams = array_values(array_filter(array_map('trim', explode(',', $sigMatch[2])), fn($p) => $p !== ''));
            }
        }
        $eventType = strtoupper($directive);
        $headerLineNo = $cleanLineNumbers[$i] ?? ($i + 1);
        $fileShort = basename($blockSourceName);
        if (ActionsRunner::isBuiltinFunction($eventQual)) {
            throw new \RuntimeException(
                "Function '{$eventQual}' already exists as a built-in system function near line {$headerLineNo} in {$fileShort}"
            );
        }
        if (!str_contains($eventQual, '.') && preg_match('/^cmd_(.+)$/i', $eventQual, $cmdMatch) && GameEngine::isReservedCommand($cmdMatch[1])) {
            throw new \RuntimeException(
                "Command '{$cmdMatch[1]}' is reserved by the game engine and cannot be redefined ('{$eventQual}') near line {$headerLineNo} in {$fileShort}"
            );
        }
        $actionLines = [];
        $actionStartIndex = $i + 1;
        $i++;
        while ($i < $total) {
            $subLine = $cleanLines[$i];
            $subTokens = preg_split('/\s+/', $subLine);
            $subDir = strtoupper($subTokens[0] ?? '');
            $subNext = strtoupper($subTokens[1] ?? '');

            if (in_array($subDir, ['EVENT', 'SUB', 'FUNCTION', 'END_SCRIPTS', 'END_EVENTS', 'END_WORLD', 'ROOMS', 'ITEMS', 'CHARACTERS', 'LINKS'], true)) {
                break;
            }
            if (
                $subDir === 'END_EVENT' || $subDir === 'END_SUB' || $subDir === 'END_FUNCTION' ||
                ($subDir === 'END' && in_array($subNext, ['EVENT', 'SUB', 'FUNCTION', 'EVENTS', 'SCRIPTS', 'WORLD'], true))
            ) {
                $i++;
                break;
            }
            $actionLines[] = $subLine;
            $i++;
        }

        $actionText = implode("\n", $actionLines);
        $actionsStartLine = $cleanLineNumbers[$actionStartIndex] ?? (($cleanLineNumbers[$actionStartIndex - 1] ?? 0) + 1);
        $event = new Event($eventQual, $eventType, null, $formalParams, $blockSourceName, $fileShort, $actionsStartLine);
        $event->actions = $actionText;
        $world->registerEvent($event);
    }

    /**
     * Parses SmallBasic script definitions (EVENT, SUB, FUNCTION blocks) and registers them
     * into an existing running World, replacing any existing handler with the same name.
     * Mirrors DimensioneX Java ViewAdmin.addCode() / SmallBasicLoader.load(systemDir, true).
     *
     * @return array<int, string> List of registered event/sub/function IDs
     */
    public function loadScriptCode(World $world, string $code, string $sourceName = 'console'): array
    {
        $cleanLines = [];
        $cleanLineNumbers = [];
        $cleanLineSources = [];
        $inScripts = true;
        $visited = [];

        $this->tokenizeSource(
            $code,
            $sourceName,
            $inScripts,
            $cleanLines,
            $cleanLineNumbers,
            $cleanLineSources,
            $visited
        );

        $total = count($cleanLines);
        $i = 0;
        $loaded = [];

        while ($i < $total) {
            $line = $cleanLines[$i];
            $tokens = preg_split('/\s+/', $line);
            $directive = strtoupper($tokens[0] ?? '');
            $nextToken = strtoupper($tokens[1] ?? '');

            if ($directive === 'EVENT' || $directive === 'SUB' || $directive === 'FUNCTION') {
                $rawSig = trim(substr($line, strlen($tokens[0])));
                $eventQual = $tokens[1] ?? '';
                if (preg_match('/^([A-Za-z0-9_.]+)(?:\s*\(.*\))?$/s', $rawSig, $sigMatch)) {
                    $eventQual = trim($sigMatch[1]);
                }
                if ($eventQual === '') {
                    $lineNo = $cleanLineNumbers[$i] ?? ($i + 1);
                    throw new \RuntimeException("Missing name for {$directive} near line {$lineNo} in {$sourceName}");
                }
                // Replace any existing case-insensitive duplicate handler cleanly
                foreach (array_keys($world->events) as $existingKey) {
                    if (strcasecmp($existingKey, $eventQual) === 0 && $existingKey !== $eventQual) {
                        unset($world->events[$existingKey]);
                    }
                }
                $this->parseScriptBlock($directive, $line, $tokens, $cleanLines, $cleanLineNumbers, $cleanLineSources, $total, $i, $sourceName, $world);
                $loaded[] = $eventQual;
            } elseif (
                in_array($directive, ['EVENTS', 'SCRIPTS', 'END_EVENTS', 'END_SCRIPTS'], true) ||
                ($directive === 'END' && in_array($nextToken, ['EVENTS', 'SCRIPTS'], true))
            ) {
                $i++;
            } else {
                $lineNo = $cleanLineNumbers[$i] ?? ($i + 1);
                throw new \RuntimeException("Unknown scripting object: {$tokens[0]} near line {$lineNo} in {$sourceName}");
            }
        }

        return $loaded;
    }

    /**
     * Resolves the skin folder URL for a given skin ID based on IMAGESFOLDER and baseUrl.
     *
     * In DimensioneX / DimensioneY:
     * - If IMAGESFOLDER is a full URL (e.g. 'https://www.dimensionex.net/pics/'):
     *   The skin folder resides parallel to pics: 'https://www.dimensionex.net/skins/<skinId>/'
     * - If IMAGESFOLDER contains localhost but baseUrl is configured with a real host (non-localhost),
     *   baseUrl takes precedence.
     * - If IMAGESFOLDER is a relative path or empty:
     *   The skin folder is resolved against baseUrl from config.
     * - If no baseUrl, falls back to relative '/skins/<skinId>/'.
     */
    public function resolveSkinFolderUrl(string $skinId, string $imagesFolder): string
    {
        $skinId = trim($skinId);
        $img = trim($imagesFolder);

        $isLocalImg = (str_contains($img, 'localhost') || str_contains($img, '127.0.0.1'));
        $base = rtrim((string)$this->baseUrl, '/');
        $hasRealBase = (!empty($base) && !str_contains($base, 'localhost') && !str_contains($base, '127.0.0.1'));

        // If imagesFolder contains localhost but baseUrl is configured with a real host,
        // baseUrl takes precedence over localhost:
        if ($isLocalImg && $hasRealBase) {
            return "{$base}/skins/{$skinId}/";
        }

        // 1. If imagesFolder is an absolute HTTP/HTTPS URL
        if (str_starts_with($img, 'http://') || str_starts_with($img, 'https://')) {
            $trimmed = rtrim($img, '/');
            $lastSlash = strrpos($trimmed, '/');
            if ($lastSlash !== false && $lastSlash >= 8) { // past http:// or https://
                $parent = substr($trimmed, 0, $lastSlash + 1);
                return rtrim($parent, '/') . "/skins/{$skinId}/";
            }
            return rtrim($img, '/') . "/skins/{$skinId}/";
        }

        // 2. Relative or empty imagesFolder: resolve against baseUrl if available
        if (!empty($img)) {
            $trimmed = rtrim($img, '/');
            $lastSlash = strrpos($trimmed, '/');
            if ($lastSlash !== false) {
                $parent = substr($trimmed, 0, $lastSlash + 1);
                if (str_starts_with($parent, '/')) {
                    return $base ? "{$base}{$parent}skins/{$skinId}/" : "{$parent}skins/{$skinId}/";
                }
                return $base ? "{$base}/{$parent}skins/{$skinId}/" : "{$parent}skins/{$skinId}/";
            }
        }

        if (!empty($base)) {
            return "{$base}/skins/{$skinId}/";
        }

        return "/skins/{$skinId}/";
    }

    /**
     * Resolves an image URL relative to IMAGESFOLDER and base URL.
     */
    protected function resolveImageUrl(string $rawUrl, string $imagesFolder): string
    {
        $rawUrl = trim($rawUrl);
        if (str_starts_with($rawUrl, 'http://') || str_starts_with($rawUrl, 'https://')) {
            return $rawUrl;
        }

        if (str_starts_with($rawUrl, '/')) {
            return $this->baseUrl ? $this->baseUrl . $rawUrl : $rawUrl;
        }

        $folder = rtrim($imagesFolder, '/');
        if (!empty($folder)) {
            if (str_starts_with($folder, '/')) {
                return $this->baseUrl ? "{$this->baseUrl}{$folder}/{$rawUrl}" : "{$folder}/{$rawUrl}";
            }
            return "{$folder}/{$rawUrl}";
        }

        return $rawUrl;
    }
}
