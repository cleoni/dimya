<?php
declare(strict_types=1);

namespace Dimx;

/**
 * Panel
 *
 * Command panel container grouping interactive UI controls (buttons, textboxes, dropdowns).
 */
class Panel
{
    public string $id = '';

    /** @var array<string, Ctrl> Controls collection indexed by control ID */
    public array $buttons = [];

    public ?string $hasFocus = null;

    public function __construct(string $id = 'default')
    {
        $this->id = $id;
        $this->addButton(new Ctrl('go', Ctrl::TYPE_GHOST, 'Go', 'Go ...', '', null, 'O'));
        $this->addButton(new Ctrl('look', Ctrl::TYPE_GHOST, 'Look', 'Look ...', '', null, 'O'));
    }

    public function addButton(Ctrl $ctrl): void
    {
        $this->buttons[$ctrl->id] = $ctrl;
    }

    public function removeButton(string $id): void
    {
        unset($this->buttons[$id]);
        foreach ($this->buttons as $k => $btn) {
            if (strcasecmp($k, $id) === 0) {
                unset($this->buttons[$k]);
            }
        }
    }

    public function getButton(string $id): ?Ctrl
    {
        if (isset($this->buttons[$id])) {
            return $this->buttons[$id];
        }
        foreach ($this->buttons as $k => $btn) {
            if (strcasecmp($k, $id) === 0) {
                return $btn;
            }
        }
        return null;
    }

    /**
     * Renders all panel controls into HTML.
     */
    public function toHtml(
        ?Skin $skin = null,
        ?World $world = null,
        ?DimxObject $owner = null,
        mixed $agent = null,
        mixed $target = null,
        bool $wrapForm = false
    ): string {
        $controlsHtml = '';
        foreach ($this->buttons as $ctrl) {
            // In the HTML presentation layer, clicking an object/character triggers the 'click' action directly,
            // and clicking a link icon or onscreen link triggers the 'go' action automatically;
            // these commands are always active and should not be rendered as buttons inside #ctrls.
            if (in_array(strtolower($ctrl->id), ['click', 'go'], true)) {
                continue;
            }
            $controlsHtml .= $ctrl->toHtml($skin, $world, $owner, $agent, $target);
        }

        if ($wrapForm) {
            $action = ($world !== null) ? $world->getNavigatorUrl() : 'multiplayer.php';
            $html = '<form id="panel_' . htmlspecialchars($this->id, ENT_QUOTES) . '"'
                . ' method="POST" action="' . htmlspecialchars($action, ENT_QUOTES) . '" style="margin:0">'
                . '<input type="hidden" name="view" value="scene" />'
                . '<input type="hidden" name="arg0" value="" />'
                . '<input type="hidden" name="arg1" value="" />'
                . '<input type="hidden" name="cmd" value="" />'
                . $controlsHtml
                . '</form>';
            return str_replace("\n", '', $html);
        }

        return "<div class=\"dimx-panel\" id=\"panel_" . htmlspecialchars($this->id, ENT_QUOTES) . "\">\n"
            . $controlsHtml
            . "</div>\n";
    }

    /**
     * Factory to generate the standard DimensioneX default command panel.
     */
    public static function createDefaultPanel(): self
    {
        $panel = new self('default');
        $panel->addButton(new Ctrl('look', Ctrl::TYPE_BUTTON, 'Look', 'Look around or inspect object', 'onLook', null, 'O'));
        $panel->addButton(new Ctrl('click', Ctrl::TYPE_BUTTON, 'Click', 'Inspect or interact with object', 'onClick', null, 'O'));
        $panel->addButton(new Ctrl('go', Ctrl::TYPE_BUTTON, 'Go', 'Travel in a direction or passage', 'onGo', null, 'O'));
        $panel->addButton(new Ctrl('use', Ctrl::TYPE_BUTTON, 'Use', 'Use an item', 'onUse', null, 'O'));
        $panel->addButton(new Ctrl('use2', Ctrl::TYPE_BUTTON, 'Use with', 'Use an item with another object', 'onUseWith', null, 'OO'));
        $panel->addButton(new Ctrl('open', Ctrl::TYPE_BUTTON, 'Open', 'Open a container or door', 'onOpen', null, 'O'));
        $panel->addButton(new Ctrl('close', Ctrl::TYPE_BUTTON, 'Close', 'Close a container or door', 'onClose', null, 'O'));
        $panel->addButton(new Ctrl('pick', Ctrl::TYPE_BUTTON, 'PickUp', 'Pick up item', 'whenPicked', null, 'O'));
        $panel->addButton(new Ctrl('drop', Ctrl::TYPE_BUTTON, 'Drop', 'Drop an item', 'whenDropped', null, 'O'));
        $panel->addButton(new Ctrl('search', Ctrl::TYPE_BUTTON, 'Search', 'Search for hidden items', 'onSearch', null, ''));
        $panel->addButton(new Ctrl('hide', Ctrl::TYPE_BUTTON, 'Hide', 'Hide an item', 'onHide', null, 'O'));
        $panel->addButton(new Ctrl('put', Ctrl::TYPE_BUTTON, 'Put', 'Put an item into something', 'onPut', null, 'OO'));		
        $panel->addButton(new Ctrl('give', Ctrl::TYPE_BUTTON, 'Give', 'Give an item to another character', 'onReceiveItem', null, 'OO'));
        $panel->addButton(new Ctrl('enter', Ctrl::TYPE_BUTTON, 'Enter', 'Enter vehicle', 'onEnter', null, 'O'));
        $panel->addButton(new Ctrl('exit', Ctrl::TYPE_BUTTON, 'Exit', 'Exit vehicle', 'onExit', null, ''));
        $panel->addButton(new Ctrl('txtBox', Ctrl::TYPE_TEXTBOX, '', 'Enter speech or action...'));
        $panel->addButton(new Ctrl('say', Ctrl::TYPE_BUTTON, 'Say', 'Speak to characters in the room', 'onSay', null, 'TO'));
        $panel->addButton(new Ctrl('help', Ctrl::TYPE_BUTTON, 'Help', 'Show help instructions', '', null, ''));
        $panel->addButton(new Ctrl('profile', Ctrl::TYPE_BUTTON, 'Profile', 'Manage player profile', 'onProfile', null, ''));
        $panel->addButton(new Ctrl('save', Ctrl::TYPE_BUTTON, 'Save', 'Save current player data', 'onSave', null, 'T'));
        $panel->addButton(new Ctrl('logout', Ctrl::TYPE_BUTTON, 'Disconnect', 'Logout from the world', 'onQuit', null, ''));
        return $panel;
    }

    /**
     * Factory to generate the DimensioneX prebuilt 'chat' command panel.
     * Allows Look, Click, Use, speech box (txtBox), Say, Profile, Save, and Disconnect (logout) commands.
     */
    public static function createChatPanel(): self
    {
        $panel = new self('chat');
        $panel->addButton(new Ctrl('look', Ctrl::TYPE_BUTTON, 'Look', 'Look around or inspect object', 'onLook', null, 'O'));
        $panel->addButton(new Ctrl('click', Ctrl::TYPE_BUTTON, 'Click', 'Inspect or interact with object', 'onLook', null, 'O'));
        $panel->addButton(new Ctrl('use', Ctrl::TYPE_BUTTON, 'Use', 'Use an item or activate mechanism', 'onUse', null, 'O'));
        $panel->addButton(new Ctrl('txtBox', Ctrl::TYPE_TEXTBOX, '', 'Enter speech...'));
        $panel->addButton(new Ctrl('say', Ctrl::TYPE_BUTTON, 'Say', 'Speak to characters in the room', 'onSay', null, 'TO'));
        $panel->addButton(new Ctrl('profile', Ctrl::TYPE_BUTTON, 'Profile', 'Manage player profile', 'onProfile', null, ''));
        $panel->addButton(new Ctrl('save', Ctrl::TYPE_BUTTON, 'Save', 'Save current player data', 'onSave', null, 'T'));
        $panel->addButton(new Ctrl('logout', Ctrl::TYPE_BUTTON, 'Disconnect', 'Logout from the world', 'onQuit', null, ''));
        return $panel;
    }

    /**
     * Returns the list of command identifiers accepted by this panel.
     * Buttons and commands (excluding pure UI controls like labels/textboxes) are commands.
     *
     * @return array<string>
     */
    public function getAvailableCommands(): array
    {
        $cmds = [];

        foreach ($this->buttons as $ctrl) {
            if ($ctrl->type === Ctrl::TYPE_BUTTON || $ctrl->type === Ctrl::TYPE_SUBMIT || $ctrl->type === Ctrl::TYPE_CMD) {
                $cmdId = strtolower($ctrl->id);
                if (!empty($cmdId)) {
                    $cmds[] = $cmdId;
                    if ($cmdId === 'use2') {
                        $cmds[] = 'usewith';
                    }
                }
            }
        }

        // Move / navigation / rotation commands are always valid in DimensioneX
        foreach (['go', 'rotl', 'rotr', 'rev'] as $navCmd) {
            if (!in_array($navCmd, $cmds, true)) {
                $cmds[] = $navCmd;
            }
        }
        return array_values(array_unique($cmds));
    }

    /**
     * Check if a specific command is allowed by this panel.
     */
    public function isCommandAllowed(string $cmd): bool
    {
        $cmd = strtolower(trim($cmd));
        // System connection handshake commands like 'login' are always permitted
        if ($cmd === 'login') {
            return true;
        }
        // Move / rotation commands are always valid and produce effect whenever there is a valid link/face
        if ($cmd === 'go' || in_array($cmd, ['n', 's', 'e', 'w', 'u', 'd', 'north', 'south', 'east', 'west', 'up', 'down', 'rotl', 'rotr', 'rev', 'rotate'], true)) {
            return true;
        }
        // Look and click commands are always valid to inspect objects
        if (in_array($cmd, ['look', 'click'], true)) {
            return true;
        }
        $allowed = $this->getAvailableCommands();
        return in_array($cmd, $allowed, true);
    }

    public function __toString(): string
    {
        $btnIds = array_map(fn($b) => $b->id, $this->buttons);
        return $this->id . ': ' . implode(', ', $btnIds);
    }

    /**
     * Generate HTML snapshot fragment for this panel.
     */
    public function htmlAdminSnapshot(): string
    {
        return "<li> " . htmlspecialchars((string)$this, ENT_QUOTES, 'UTF-8') . "</li>\n";
    }
}
