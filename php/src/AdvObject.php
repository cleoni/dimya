<?php
declare(strict_types=1);

namespace Dimx;

/**
 * AdvObject
 *
 * Game's base adventure object. Character, Item, Link, and Room are AdvObjects.
 * Handles spatial positioning, containment, facing, visibility, capacity/volume,
 * and media representation.
 */
class AdvObject extends DimxObject
{
    public const SHOW_OFFSCREEN = 0;
    public const SHOW_ONSCREEN  = 1;
    public const SHOW_ICON      = 2;

    public ?string $icon = null;
    public int $capacity = 5;
    public int $volume = 1;
    public string $description = '';
    public ?AdvObject $container = null;
    public string $defContainer = '';

    /** @var array<string, Image> Direction-indexed Image objects ('N', 'S', 'E', 'W') */
    public array $images = [];

    public int $showmode = self::SHOW_OFFSCREEN;
    public string $facing = 'N';
    public bool $hidden = false;
    public bool $invisible = false;
    public int $showX = -1;
    public int $showY = -1;
    public ?string $showFor = null;

    /** @var array<string, string> Map of dynamically attached eventId => sourceEventId */
    public array $attachedEvents = [];

    public function __construct(
        ?World $world = null,
        string $name = '',
        string $id = '',
        string $description = '',
        ?string $icon = null,
        string|array $attrList = '',
        int $capacity = 5,
        int $volume = 1,
        bool $setDefShowpos = true,
        string $defContainer = ''
    ) {
        parent::__construct($id, $name, $world);
        $this->description = $description;
        $this->icon = $icon;
        $this->capacity = $capacity;
        $this->volume = $volume;
        $this->defContainer = $defContainer;

        if ($setDefShowpos) {
            $this->showX = -1;
            $this->showY = -1;
        }

        if (!empty($attrList)) {
            $this->setAttrList($attrList);
        }
    }

    /**
     * Check if this object contains an object with ID $whatId.
     */
    public function contains(string $whatId): bool
    {
        return isset($this->contents[$whatId]);
    }

    /**
     * Locate the enclosing Room of this object by walking up the container hierarchy.
     */
    public function getRoom(): ?Room
    {
        $cur = $this;
        while ($cur !== null) {
            if ($cur instanceof Room) {
                return $cur;
            }
            $cur = $cur->container;
        }
        return null;
    }

    /**
     * Returns true if this object has container capacity.
     */
    public function isContainer(): bool
    {
        return $this->capacity > 0;
    }

    /**
     * Compute remaining free space in this container.
     */
    public function getFreeSpace(): int
    {
        if ($this->capacity <= 0) {
            return PHP_INT_MAX;
        }
        $used = 0;
        foreach ($this->contents as $child) {
            $used += $child->volume;
        }
        return max(0, $this->capacity - $used);
    }

    /**
     * Compute used space in this container.
     */
    public function getUsedSpace(): int
    {
        $used = 0;
        foreach ($this->contents as $child) {
            $used += $child->volume;
        }
        return $used;
    }

    /**
     * List all images associated with directional faces.
     */
    public function listImages(): string
    {
        if (empty($this->images)) {
            return '';
        }
        $parts = [];
        foreach ($this->images as $face => $img) {
            if ($img instanceof Image) {
                $parts[] = "{$face}=" . $img->toDXW();
            } else {
                $parts[] = "{$face}=" . (string)$img;
            }
        }
        return implode('<BR>', $parts);
    }

    /**
     * Sets an image for a specific direction face.
     */
    public function setImage(string $face, Image $image): bool
    {
        $face = strtoupper(trim($face)) ?: 'N';
        $this->images[$face] = $image;
        return true;
    }

    /**
     * Check if this object has multiple directional images/faces.
     */
    public function hasSeveralFaces(): bool
    {
        return count($this->images) > 1;
    }

    /**
     * Returns the exact image for the specified face, or null if undefined.
     */
    public function getExactImage(string $face): ?Image
    {
        $face = strtoupper(trim($face));
        return $this->images[$face] ?? null;
    }

    /**
     * Returns the image for the specified facing direction, falling back to 'N' or first image.
     */
    public function getImageForFacing(string $face): ?Image
    {
        if (empty($this->images)) {
            return null;
        }
        $face = strtoupper(trim($face));
        if (isset($this->images[$face])) {
            return $this->images[$face];
        }
        return $this->images['N'] ?? reset($this->images) ?: null;
    }

    /**
     * DimensioneX compatibility alias for getImageForFacing.
     */
    public function getNearestImage(string $face): ?Image
    {
        return $this->getImageForFacing($face);
    }

    /**
     * Return this object's icon URL resolved against world->imagesFolder, or $defaultIcon if unset.
     */
    public function getResolvedIcon(?string $defaultIcon = null): string
    {
        if ($this->icon !== null && $this->icon !== '') {
            return $this->world !== null
                ? $this->world->resolveImageUrl($this->icon)
                : $this->icon;
        }
        return $defaultIcon ?? '';
    }

    /**
     * Return DimensioneX type prefix identifier ('i'=item, 'c'=character, 'w'=way/link, 'r'=room, 'o'=object).
     */
    public function getTypePrefix(): string
    {
        if ($this->isanItem()) {
            return 'i';
        }
        if ($this->isaCharacter()) {
            return 'c';
        }
        if ($this->isLink()) {
            return 'w';
        }
        if ($this->isaRoom()) {
            return 'r';
        }
        return 'o';
    }

    /**
     * Check if this object can be opened and closed (has 'open' declared or dynamic property, or has 'locked').
     */
    public function isOpenable(): bool
    {
        if ($this->varExists('openable')) {
            $openableVal = $this->getProperty('openable');
            if ($openableVal === false || $openableVal === 0 || $openableVal === '0' || (is_string($openableVal) && strtolower(trim($openableVal)) === 'false')) {
                return false;
            }
        }
        foreach ($this->properties as $k => $v) {
            $kl = strtolower((string)$k);
            if ($kl === 'open' || $kl === 'locked') {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if this object can be picked up.
     * Items are not pickable unless explicitly declared with pickable=1 or pickable in attributes.
     */
    public function isPickable(): bool
    {
        if (property_exists($this, 'pickable')) {
            return (bool)$this->pickable;
        }
        $val = $this->getProperty('pickable');
        if ($val === null) {
            return false;
        }
        if (is_bool($val)) {
            return $val;
        }
        if (is_numeric($val)) {
            return (int)$val !== 0;
        }
        return !empty($val) && strtolower((string)$val) !== 'false';
    }

    /**
     * Check if this object is currently open. Non-openable objects are open by default.
     */
    public function isOpen(): bool
    {
        if ($this->isOpenable()) {
            $val = property_exists($this, 'open') ? $this->open : $this->getProperty('open');
            if (is_bool($val)) {
                return $val;
            }
            if (is_numeric($val)) {
                return (int)$val !== 0;
            }
            return !empty($val) && strtolower((string)$val) !== 'false';
        }
        return true;
    }

    /**
     * Check if this object is currently locked.
     */
    public function isLocked(): bool
    {
        $val = property_exists($this, 'locked') ? $this->locked : $this->getProperty('locked');
        if ($val === null) {
            $val = $this->getProperty('locked');
        }
        if ($val === null) {
            return false;
        }
        if (is_bool($val)) {
            return $val;
        }
        if (is_numeric($val)) {
            return (int)$val !== 0;
        }
        return !empty($val) && strtolower((string)$val) !== 'false';
    }

    /**
     * Check if this object is currently hidden.
     * Objects are visible by default unless explicitly specified with hidden=1 (or hidden flag in ATTRLIST).
     */
    public function isHidden(): bool
    {
        if (property_exists($this, 'hidden') && $this->hidden === true) {
            return true;
        }

        $val = $this->getProperty('hidden');
        if ($val === null || $val === false || $val === 0 || $val === '0' || $val === '') {
            return false;
        }
        if (is_numeric($val)) {
            return (int)$val > 0;
        }
        if (is_bool($val)) {
            return $val;
        }
        return strtolower((string)$val) === 'true';
    }

    /**
     * Check if this object can be hidden (true unless hideable=false/0).
     */
    public function isHideable(): bool
    {
        if ($this->hasProperty('hideable')) {
            $val = $this->getProperty('hideable');
            if ($val === false || $val === 0 || $val === '0' || (is_string($val) && strtolower(trim($val)) === 'false')) {
                return false;
            }
        }
        return true;
    }

    /**
     * Hide this object inside its enclosing room or item container (AdvObject.java:hide).
     */
    public function hide(string &$errMsg = ''): bool
    {
        if ($this->isHidden()) {
            $errMsg = "It's hidden, already.";
            return false;
        }
        if (!$this->isHideable()) {
            $errMsg = "Can't hide it";
            return false;
        }
        if ($this->container instanceof Room || $this->container instanceof Item) {
            $this->hidden = true;
            $this->setProperty('hidden', 1);
            return true;
        }
        $errMsg = "Can't hide it";
        return false;
    }

    /**
     * Check if this object is currently invisible.
     */
    public function isInvisible(): bool
    {
        $val = property_exists($this, 'invisible') ? $this->invisible : $this->getProperty('invisible');
        if ($val === null) {
            $val = $this->getProperty('invisible');
        }
        if ($val === null) {
            return false;
        }
        if (is_bool($val)) {
            return $val;
        }
        if (is_numeric($val)) {
            return (int)$val !== 0;
        }
        return !empty($val) && strtolower((string)$val) !== 'false';
    }

    /**
     * Check if this object is physically accessible to the specified entity.
     */
    public function isAccessibleFrom(AdvObject $from): bool
    {
        if (isset($from->contents[$this->id])) {
            return true;
        }
        $myCont = $from->container;
        $cont   = $this->container;
        if ($myCont !== null && ($myCont === $cont || $myCont === $this)) {
            return true;
        }
        if ($cont instanceof AdvObject && $cont->isanItem() && !$cont->isVehicle()) {
            if ($cont->isOpen() && ($cont->container === $myCont || $cont->container === $from)) {
                return true;
            }
        }
        if ($this->isLink() && $this instanceof Link) {
            if ($myCont instanceof AdvObject && $myCont->isVehicle()) {
                return false;
            }
            $fromRoom = $from->getRoom();
            if ($fromRoom !== null && (isset($this->fromto[$fromRoom->id]) || $fromRoom->getWay($this->id) !== null || ($this->isBidirectional && $this->leadsTo($fromRoom->id)))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Open this object. Fires beforeOpen and onOpen events.
     */
    public function open(?Character $agent = null): bool
    {
        if (!$this->isOpenable()) {
            return false;
        }

        if ($agent !== null && $this->world !== null) {
            $allow = $this->world->fireEvent('beforeOpen', $this, $agent, null);
            if ($allow === false || $allow === 0 || $allow === '0') {
                return false;
            }
        }

        if ($this->isOpen()) {
            if ($agent !== null) {
                $label = ($this instanceof Link && ($r = $agent->getRoom()) !== null)
                    ? $this->getName($r->id)
                    : $this->getName();
                $agent->display(I18n::t("<b>%s</b> is already open.", $label));
            }
            return false;
        }

        if ($this->isLocked()) {
            if ($agent !== null) {
                $agent->display(I18n::t("It's locked."));
            }
            return false;
        }

        if (property_exists($this, 'open')) {
            $this->open = true;
        }
        $this->setProperty('open', 1);

        if ($this->world !== null) {
            $this->world->fireEvent('onOpen', $this, $agent, null);
        }

        return true;
    }

    /**
     * Close this object. Fires onClose event.
     */
    public function close(?Character $agent = null): bool
    {
        if (!$this->isOpenable()) {
            return false;
        }

        if (!$this->isOpen()) {
            return false;
        }

        if (property_exists($this, 'open')) {
            $this->open = false;
        }
        $this->setProperty('open', 0);

        if ($this->world !== null) {
            $this->world->fireEvent('onClose', $this, $agent, null);
        }

        return true;
    }

    /**
     * Get contents, optionally hiding contents of closed containers.
     *
     * @return array<string, AdvObject>
     */
    public function getContents(bool $checkOpen = false): array
    {
        if ($checkOpen && ($this->isVehicle() || ($this->isanItem() && !$this->isOpen()))) {
            return [];
        }
        return $this->contents;
    }

    /**
     * Determine whether this object is near target object or link.
     * Matches DimensioneX Java AdvObject.isNear().
     */
    public function isNear(string|AdvObject $targ): bool
    {
        $target = is_string($targ) ? ($this->world?->getObjectExt($targ) ?? $this->world?->contents[$targ] ?? null) : $targ;
        if ($target === null) {
            return false;
        }

        if ($target === $this) {
            $this->world?->log("The two objects coincide then are near");
            return true;
        }

        if ($this->container !== null && $this->container === $target->container) {
            $this->world?->log("The two objects are located in the same room");
            return true;
        }

        if ($target->container === $this) {
            $this->world?->log("Object #1 contains object #2");
            return true;
        }

        if ($this->isLink() && $this instanceof Link && !$target->isLink() && $target->container !== null) {
            if ($this->startsFrom($target->container->id) || ($this->isBidirectional && $this->leadsTo($target->container->id))) {
                $this->world?->log("The way is near the object");
                return true;
            }
        } elseif (!$this->isLink() && $target->isLink() && $target instanceof Link && $this->container !== null) {
            if ($target->startsFrom($this->container->id) || ($target->isBidirectional && $target->leadsTo($this->container->id))) {
                $this->world?->log("The object is near the way");
                return true;
            }
        }

        return false;
    }

    /**
     * Move this object into target container, checking volume and capacity.
     */
    public function move(AdvObject $target, bool $checkOpen = false): bool
    {
        if ($this instanceof Room) {
            $this->triggerError("ERROR: ROOM objects cannot be moved.");
            return false;
        }

        if ($this->container === $target) {
            return true;
        }

        if ($checkOpen && $target->isOpenable() && !$target->isOpen()) {
            $this->world?->log("itemPlace: Impossibile because object {$target->id} is not open or not suitable as a container");
            $this->world?->log("Cannot move {$this->id}: destination closed");
            return false;
        }

        // Check target container capacity
        $currentVolume = 0;
        foreach ($target->contents as $child) {
            $currentVolume += $child->volume;
        }

        if (($currentVolume + $this->volume) > $target->capacity && $target->capacity > 0) {
            // Target is full
            $this->world?->log("AdvObject.objPlace: Not enough capacity in {$target->id}");
            $this->world?->log("Not enough room in {$target->id}");
            return false;
        }

        // Remove from current container
        if ($this->container !== null) {
            $this->world?->log("Removal of {$this->id} from its container: {$this->container->id}");
            $this->container->removeObject($this);
        }

        // Add to new container
        $target->addObject($this);

        if ($this instanceof Character && $target instanceof Room) {
            if ($target->hasSeveralFaces()) {
                if ($target->getExactImage($this->facing) === null) {
                    $this->facing = (string)array_key_first($target->images);
                }
            } elseif (count($target->images) === 1) {
                $this->facing = (string)array_key_first($target->images);
            }
        }
        return true;
    }

    /**
     * Move this object to $where with full DimensioneX event chain (AdvObject.java:moveTo).
     * When $checkEvents is true, fires objRemove events (whenDropped/onExit + onLooseItem/onLoose)
     * before moving and objPlace events (whenPicked/onEnter + onReceiveItem/onReceive) after moving,
     * cancelling/restoring if any event returns false/0.
     */
    public function moveTo(AdvObject $where, ?AdvObject $agent = null, bool $checkOpen = false, bool $checkEvents = true): bool
    {
        if ($this instanceof Room) {
            $this->triggerError("ERROR: ROOM objects cannot be moved.");
            return false;
        }
        if ($this->container === $where) {
            return true;
        }
        if ($checkOpen && $where->isOpenable() && !$where->isOpen()) {
            $this->world?->log("Cannot move {$this->id}: destination closed");
            return false;
        }
        if ($where->capacity > 0 && $this->volume > $where->getFreeSpace()) {
            $this->world?->log("Not enough room in {$where->id}");
            return false;
        }

        $oldContainer = $this->container;
        $isCancelled = static function (mixed $res): bool {
            return $res === false || $res === 0 || $res === '0';
        };

        if ($oldContainer !== null && $this->world !== null) {
            $world = $this->world;
            $res = true;
            if ($oldContainer->isaCharacter()) {
                $r = $world->fireEvent('whenDropped', $this, $agent, $where);
                if ($isCancelled($r)) {
                    $res = false;
                }
            } else {
                $r = $world->fireEvent('onExit', $this, $agent, $where);
                if ($isCancelled($r)) {
                    $res = false;
                }
            }

            if (($res || !$checkEvents) && $this->world !== null) {
                if ($this->isanItem()) {
                    $r = $world->fireEvent('onLooseItem', $oldContainer, $agent, $this);
                    if ($isCancelled($r)) {
                        $res = false;
                    }
                } else {
                    $looseTarget = ($agent !== null) ? $where : $this;
                    $r = $world->fireEvent('onLoose', $oldContainer, $agent, $looseTarget);
                    if ($isCancelled($r)) {
                        $res = false;
                    }
                }
            }

            if ($checkEvents && !$res) {
                $world->log("WARNING: Move of {$this->id} from its container failed");
                return false;
            }
            if ($this->world === null) {
                return false;
            }
        }

        if (!$this->move($where, $checkOpen)) {
            return false;
        }

        if ($oldContainer instanceof Room) {
            $this->world?->sendCmd('refresh!scene', $oldContainer);
        }
        if ($where instanceof Room) {
            $this->world?->sendCmd('refresh!scene', $where);
        }

        if ($this->world !== null) {
            $world = $this->world;
            $placeRes = true;
            if ($where->isaCharacter()) {
                $r = $world->fireEvent('whenPicked', $this, $agent, $where);
                if ($isCancelled($r)) {
                    $placeRes = false;
                }
            } else {
                $r = $world->fireEvent('onEnter', $this, $agent, $where);
                if ($isCancelled($r)) {
                    $placeRes = false;
                }
            }

            if (($placeRes || !$checkEvents) && $this->world !== null) {
                if ($this->isanItem()) {
                    $r = $world->fireEvent('onReceiveItem', $where, $agent, $this);
                    if ($isCancelled($r)) {
                        $placeRes = false;
                    }
                } else {
                    $r = $world->fireEvent('onReceive', $where, $agent, $this);
                    if ($isCancelled($r)) {
                        $placeRes = false;
                    }
                }
            }

            if ($checkEvents && !$placeRes) {
                $stillAlive = ($this->world !== null && $world->getObjectExt($this->id) !== null);
                if ($stillAlive && $oldContainer !== null && $this->container === $where) {
                    $this->move($oldContainer, false);
                }
                $world->log("WARNING: Placing {$this->id} into {$where->id} failed.");
                return false;
            }
        }

        return true;
    }

    /**
     * Internal destruction/cleanup matching original DimensioneX AdvObject.die().
     *
     * @param bool $removeFromContainer Remove from container
     * @param int  $contentsPolicy 0=Drop to floor, 1=Recurse death, 2=Keep
     */
    public function die(bool $removeFromContainer = true, int $contentsPolicy = 0): void
    {
        $c = $this->container;
        if ($removeFromContainer) {
            $this->world?->log("Removal of {$this->id} from its container: " . ($c?->id ?? 'null'));
            if ($c !== null) {
                $c->removeObject($this);
            }
        }

        $items = array_values($this->contents);
        if ($contentsPolicy === 1) {
            $this->world?->log("Destroying all inner items of {$this->id}");
            foreach ($items as $item) {
                if ($item instanceof AdvObject) {
                    $item->die(false, 1);
                }
            }
        } elseif ($contentsPolicy === 0 && !$this->isaRoom()) {
            $this->world?->log("Dropping all inner items of {$this->id}");
            foreach ($items as $item) {
                if ($item instanceof AdvObject) {
                    if ($c !== null) {
                        $item->moveTo($c, null, false, false);
                    } else {
                        $this->removeObject($item);
                    }
                }
            }
        }

        if ($this->world !== null) {
            unset($this->world->contents[$this->id]);
            unset($this->world->items[$this->id]);
            unset($this->world->characters[$this->id]);
            unset($this->world->rooms[$this->id]);
            unset($this->world->links[$this->id]);
            $this->world = null;
        }
    }

    /**
     * Resets this object to its initial defined container (defContainer).
     * If defContainer is an expression (e.g. rndSet(setBeach)), evaluates it.
     */
    public function reset(): void
    {
        if (empty($this->defContainer) || $this->world === null) {
            return;
        }

        $targetId = trim($this->defContainer);

        // Check if defContainer is an expression like rndSet(...) or RndSet(...)
        if (preg_match('/^rndSet\s*\(\s*(.+?)\s*\)$/i', $targetId, $m)) {
            $setName = trim($m[1]);
            if (str_starts_with($setName, '$WORLD.')) {
                $setName = substr($setName, 7);
            }
            $set = $this->world->sets[$setName] ?? $this->world->getProperty($setName) ?? null;
            if (is_array($set) && !empty($set)) {
                $keys = array_keys($set);
                $randKey = $keys[array_rand($keys)];
                $val = $set[$randKey];
                if ($val instanceof AdvObject) {
                    $targetId = $val->id;
                } elseif (is_string($val) && $val !== '') {
                    $targetId = $val;
                } else {
                    $targetId = (string)$randKey;
                }
            }
        }

        $target = $this->world->getRoom($targetId)
            ?? $this->world->getItem($targetId)
            ?? $this->world->contents[$targetId]
            ?? null;

        if ($target instanceof AdvObject) {
            $this->move($target, false);
        }

        if ($this->container === null && !empty($this->world->defaultRoom)) {
            $this->world?->log("WARNING: Can't reposition '{$this->id}' in: {$this->defContainer} - Trying default place");
            $defRoom = $this->world->getRoom($this->world->defaultRoom);
            if ($defRoom instanceof AdvObject) {
                $this->move($defRoom, false);
            }
        }
    }

    /**
     * Evaluates description. If description starts with '@', invokes dynamic callback/function.
     * Openable items append open/closed state as a hint to the player.
     */
    public function evalDescription(?AdvObject $agent = null): string
    {
        $desc = $this->description;
        if (str_starts_with($desc, '@')) {
            $funcExpr = substr($desc, 1);
            if ($this->world !== null) {
                $desc = ActionsRunner::formatValue($this->world->evaluateExpression($funcExpr, $this, $agent));
            }
        }

        if ($this->isOpenable()) {
            $name = ($this instanceof Link && $agent instanceof Character && ($room = $agent->getRoom()) !== null)
                ? $this->getDisplayName($room->id)
                : (!empty($this->name) ? $this->name : $this->id);
            $statusLine = $this->isOpen()
                ? I18n::t("%s is open.", $name)
                : I18n::t("%s is closed.", $name);
            if (!empty($desc)) {
                $desc .= "\n";
            }
            $desc .= $statusLine;
        }

        return $desc;
    }

    public function isaCharacter(): bool
    {
        return false;
    }

    public function isaRoom(): bool
    {
        return false;
    }

    public function isanItem(): bool
    {
        return false;
    }

    public function isLink(): bool
    {
        return false;
    }

    public function isVehicle(): bool
    {
        return false;
    }

    public function isPlayer(): bool
    {
        return false;
    }

    /**
     * Dispatch client command (DimX DimxObject.sendCmd).
     * Overridden by World, PeopleContainer/Room, and Player.
     */
    public function sendCmd(string $cmd): bool
    {
        return false;
    }

    /**
     * Dynamically attaches or detaches an event script on this object.
     * Matches DimensioneX Java AdvObject.attachEvent().
     *
     * @param string $eventId Unqualified event ID to respond to (e.g. 'onEnter', 'whenPicked')
     * @param string $copyFromId Source event ID (or '' to detach/cancel)
     * @param Event|null $sourceEvent Source Event object (or null when detaching)
     * @return bool
     */
    public function attachEvent(string $eventId, string $copyFromId, ?Event $sourceEvent = null): bool
    {
        $eventId = trim($eventId);
        if ($eventId === '') {
            throw new \RuntimeException("Event ID is missing");
        }

        // If caller passed a qualified eventId matching this->id, strip prefix
        if (str_contains($eventId, '.')) {
            $parts = explode('.', $eventId, 2);
            if (strcasecmp($parts[0], $this->id) === 0) {
                $eventId = $parts[1];
            }
        }

        $qualifiedId = "{$this->id}.{$eventId}";

        if ($copyFromId === '' && $sourceEvent === null) {
            // Detach / cancel event
            if ($this->world !== null) {
                unset($this->world->events[$qualifiedId]);
                foreach (array_keys($this->world->events) as $k) {
                    if (strcasecmp((string)$k, $qualifiedId) === 0) {
                        unset($this->world->events[$k]);
                    }
                }
            }
            unset($this->attachedEvents[$eventId]);
            foreach (array_keys($this->attachedEvents) as $ak) {
                if (strcasecmp((string)$ak, $eventId) === 0) {
                    unset($this->attachedEvents[$ak]);
                }
            }
            return true;
        }

        if ($sourceEvent === null) {
            throw new \RuntimeException("This is not a valid event: {$copyFromId}");
        }

        $newEvent = new Event(
            $qualifiedId,
            'EVENT',
            null,
            $sourceEvent->formalParams,
            $sourceEvent->fileName,
            $sourceEvent->fileShort,
            $sourceEvent->actionsStartLine
        );
        $newEvent->actions = $sourceEvent->actions;
        $newEvent->attachedEventsId = $copyFromId;

        if ($this->world !== null) {
            foreach (array_keys($this->world->events) as $k) {
                if (strcasecmp((string)$k, $qualifiedId) === 0 && $k !== $qualifiedId) {
                    unset($this->world->events[$k]);
                }
            }
            $this->world->registerEvent($newEvent);
        }

        foreach (array_keys($this->attachedEvents) as $ak) {
            if (strcasecmp((string)$ak, $eventId) === 0 && $ak !== $eventId) {
                unset($this->attachedEvents[$ak]);
            }
        }
        $this->attachedEvents[$eventId] = $copyFromId;
        return true;
    }
}
