<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/MessageCenterCommon.php';

/**
 * Message list: receives messages from scripts (MZ_Add/MZ_AddEx), keeps them until they are
 * confirmed, deleted or expired and shows them as a tile (HTML-SDK) and optionally as HTML box
 * for the legacy WebFront.
 */
class MessageList extends IPSModuleStrict
{
    use MessageCenterCommon;

    private const LOCK_TIMEOUT = 5000;

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Caption', '');
        $this->RegisterPropertyString('Categories', (string) json_encode(self::DefaultCategories()));
        $this->RegisterPropertyInteger('MaxMessages', 100);
        $this->RegisterPropertyBoolean('NewestFirst', true);
        $this->RegisterPropertyBoolean('ShowDate', true);
        $this->RegisterPropertyBoolean('ShowSender', true);
        $this->RegisterPropertyBoolean('SubtleMeta', true);
        $this->RegisterPropertyBoolean('ParseLeading', true);
        $this->RegisterPropertyBoolean('HighlightStatus', true);
        $this->RegisterPropertyBoolean('AllowDelete', true);
        $this->RegisterPropertyBoolean('ConfirmDelete', true);
        $this->RegisterPropertyInteger('FontSize', 13);
        $this->RegisterPropertyInteger('Theme', 0);
        $this->RegisterPropertyBoolean('Compact', false);
        $this->RegisterPropertyBoolean('LegacyWebFront', false);

        $this->RegisterAttributeString('Messages', '[]');
        $this->RegisterAttributeInteger('Counter', 0);
        $this->RegisterAttributeInteger('Duration', 0);
        $this->RegisterAttributeString('HookSecret', '');
        $this->RegisterAttributeString('LegacyBackup', '{}');

        $this->RegisterTimer('Cleanup', 0, 'MZ_Cleanup($_IPS[\'TARGET\']);');

        $this->SetVisualizationType(1);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->MaintainVariable('Count', $this->Translate('Number of messages'), VARIABLETYPE_INTEGER, '', 1, true);
        $legacy = $this->ReadPropertyBoolean('LegacyWebFront');
        $this->MaintainVariable('HTML', $this->Translate('Messages (WebFront)'), VARIABLETYPE_STRING, '~HTMLBox', 2, $legacy);
        $this->ConfigureHook($legacy);
        $this->SetStatus(102);
        $this->UpdateDisplay();
    }

    public function GetVisualizationTile(): string
    {
        return $this->TileHtml($this->ComposeView([$this->DisplayData()], false));
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->HandleAction($Ident, $this->ActionParameters($Value));
    }

    // ---------------------------------------------------------------- public functions (MZ_*)

    /** Adds a message without expiry that can be confirmed. Returns the message number. */
    public function Add(string $Text, int $Category): int
    {
        return $this->AddEx($Text, $Category, 0, true, 0);
    }

    /**
     * Adds a message. $Expires: 0 = no expiry, Unix timestamp, or seconds from now (values below 10 years); a time already past = no expiry.
     * $Removable: false = no OK button, only scripts or expiry remove the message.
     * $SenderID: object ID shown in the sender column (0 = none / taken from the text).
     */
    public function AddEx(string $Text, int $Category, int $Expires, bool $Removable, int $SenderID): int
    {
        return $this->Store('', $Text, $Category, $Expires, $Removable, $SenderID);
    }

    /**
     * Adds a message in the uniform structure <date> <time> <sender ID> <title> <description>.
     * Date and time come from the moment of adding. Parameters otherwise as MZ_AddEx.
     */
    public function AddMessage(string $Title, string $Description, int $Category, int $Expires, bool $Removable, int $SenderID): int
    {
        return $this->Store(trim($Title), $Description, $Category, $Expires, $Removable, $SenderID);
    }

    /** Removes one message (also messages without OK button). */
    public function Remove(int $Number): bool
    {
        return $this->RemoveWhere(static function (array $m) use ($Number): bool
        {
            return $m['n'] === $Number;
        }) > 0;
    }

    /** Removes all messages of a category. Returns the number of removed messages. */
    public function RemoveCategory(int $Category): int
    {
        return $this->RemoveWhere(static function (array $m) use ($Category): bool
        {
            return $m['cat'] === $Category;
        });
    }

    /** Removes all messages. Returns the number of removed messages. */
    public function RemoveAll(): int
    {
        return $this->RemoveWhere(static function (array $m): bool
        {
            return true;
        });
    }

    /** All stored messages as JSON. */
    public function ExportMessages(): string
    {
        return (string) json_encode($this->LoadMessages(), JSON_UNESCAPED_UNICODE);
    }

    /** Display data of this list (used by the message overview). */
    public function GetDisplayData(): string
    {
        return (string) json_encode($this->DisplayData(), JSON_UNESCAPED_UNICODE);
    }

    /** Maximum display duration in seconds before messages are deleted automatically (0 = as set by the script). */
    public function SetDisplayDuration(int $Seconds): void
    {
        $this->WriteAttributeInteger('Duration', max(0, $Seconds));
        $this->Cleanup();
    }

    public function GetDisplayDuration(): int
    {
        return $this->ReadAttributeInteger('Duration');
    }

    /**
     * Imports messages (JSON list or object). Fields per message: text, timestamp|ts, expires|exp,
     * removable|rm, category|type|cat, sender|sid, number|n. The message number is kept if given
     * (field or numeric key of a JSON object) and still free, so scripts that stored it can still remove the message.
     * Optionally {"counter": <last number used so far>, "messages": …}: new numbers continue after it.
     * Returns the number of imported messages.
     */
    public function ImportMessages(string $Messages): int
    {
        $rows = json_decode($Messages, true);
        if (!is_array($rows)) {
            return 0;
        }
        $minCounter = 0;
        if (isset($rows['messages']) && is_array($rows['messages'])) {
            $minCounter = (int) ($rows['counter'] ?? 0);
            $rows = $rows['messages'];
        }
        if (!$this->Lock()) {
            return 0;
        }
        $count = 0;
        try {
            $messages = $this->LoadMessages();
            $used = array_flip(array_column($messages, 'n'));
            $wanted = [];
            foreach ($rows as $key => $row) {
                if (is_array($row) && isset($row['text'])) {
                    $wanted[$key] = (int) ($row['number'] ?? ($row['n'] ?? (is_int($key) && !array_is_list($rows) ? $key : 0)));
                }
            }
            $number = max($this->ReadAttributeInteger('Counter'), $minCounter, count($wanted) > 0 ? max($wanted) : 0);
            foreach ($rows as $key => $row) {
                if (!isset($wanted[$key])) {
                    continue;
                }
                $nr = $wanted[$key];
                if ($nr <= 0 || isset($used[$nr])) {
                    $nr = ++$number;
                }
                $used[$nr] = true;
                $removable = $row['removable'] ?? ($row['rm'] ?? true);
                if (is_string($removable)) {
                    $removable = !in_array(strtolower($removable), ['false', '0', ''], true);
                }
                $timestamp = (int) ($row['timestamp'] ?? ($row['ts'] ?? time()));
                $expires = max(0, (int) ($row['expires'] ?? ($row['exp'] ?? 0)));
                if ($expires > 0 && $expires <= $timestamp) {
                    $expires = 0; // expiry before creation: never expired
                }
                $messages[] = [
                    'n'    => $nr,
                    'ts'   => (int) ($row['timestamp'] ?? ($row['ts'] ?? time())),
                    'text' => (string) $row['text'],
                    'cat'  => (int) ($row['category'] ?? ($row['type'] ?? ($row['cat'] ?? 0))),
                    'exp'  => $expires,
                    'rm'   => (bool) $removable,
                    'sid'  => (int) ($row['sender'] ?? ($row['sid'] ?? 0)),
                    'ti'   => (string) ($row['title'] ?? ($row['ti'] ?? ''))
                ];
                $count++;
            }
            usort($messages, static function (array $a, array $b): int
            {
                return [$a['ts'], $a['n']] <=> [$b['ts'], $b['n']];
            });
            $this->WriteAttributeInteger('Counter', $number);
            $this->SaveMessages($messages);
        } finally {
            $this->Unlock();
        }
        $this->Cleanup();
        return $count;
    }

    /** Removes expired messages and plans the next check (called by the timer). */
    public function Cleanup(): void
    {
        $duration = $this->ReadAttributeInteger('Duration');
        $exempt = $this->ExemptCategories();
        $now = time();
        $this->RemoveWhere(function (array $m) use ($duration, $exempt, $now): bool
        {
            $expiry = $this->EffectiveExpiry($m, isset($exempt[$m['cat']]) ? 0 : $duration);
            return $expiry > 0 && $expiry <= $now;
        }, true);
    }

    // ---------------------------------------------------------------- migration from a script based message board

    /**
     * Takes over the messages of a script based message board: the script's child string variable that holds
     * the messages as JSON ({"<number>": {"text", "timestamp", "expires", "removable", "type"}, …}) and its
     * integer child with the last number. Numbers are kept. Returns the number of imported messages.
     */
    public function MigrateImport(int $ScriptID): int
    {
        [$data, $counter] = $this->LegacyData($ScriptID);
        if (count($data) === 0) {
            echo $this->Translate('No messages found below the selected script.');
            return 0;
        }
        $count = $this->ImportMessages((string) json_encode(['counter' => $counter, 'messages' => $data]));
        echo sprintf($this->Translate('%d messages taken over.'), $count);
        return $count;
    }

    /**
     * Replaces the content of the selected script by a short forwarding to this message list, so that existing
     * calls IPS_RunScriptWaitEx(<script>, ['action' => 'add'|'remove'|'removeAll'|'removeType', …]) keep working.
     * The previous content is kept in the instance and can be restored with MigrateRevert.
     */
    public function MigrateForward(int $ScriptID): bool
    {
        if (!IPS_ScriptExists($ScriptID)) {
            echo $this->Translate('Please select a script.');
            return false;
        }
        $backups = json_decode($this->ReadAttributeString('LegacyBackup'), true) ?: [];
        $old = IPS_GetScriptContent($ScriptID);
        if (strpos($old, 'MESSAGE CENTER FORWARDING') === false) {
            $backups[(string) $ScriptID] = $old;
            $this->WriteAttributeString('LegacyBackup', (string) json_encode($backups));
        }
        IPS_SetScriptContent($ScriptID, $this->ForwardingScript());
        echo sprintf($this->Translate('Script #%d now forwards to this message list.'), $ScriptID);
        return true;
    }

    /** Restores the content the script had before MigrateForward. */
    public function MigrateRevert(int $ScriptID): bool
    {
        $backups = json_decode($this->ReadAttributeString('LegacyBackup'), true) ?: [];
        if (!isset($backups[(string) $ScriptID]) || !IPS_ScriptExists($ScriptID)) {
            echo $this->Translate('No saved content for this script.');
            return false;
        }
        IPS_SetScriptContent($ScriptID, $backups[(string) $ScriptID]);
        unset($backups[(string) $ScriptID]);
        $this->WriteAttributeString('LegacyBackup', (string) json_encode($backups));
        echo sprintf($this->Translate('Previous content of script #%d restored.'), $ScriptID);
        return true;
    }

    // ---------------------------------------------------------------- internal

    protected function HandleAction(string $action, array $p): void
    {
        switch ($action) {
            case 'Remove':
                $this->RemoveWhere(static function (array $m) use ($p): bool
                {
                    return $m['n'] === $p['n'] && $m['rm'];
                });
                break;
            case 'RemoveCategory':
                $this->RemoveWhere(static function (array $m) use ($p): bool
                {
                    return $m['cat'] === $p['c'] && $m['rm'];
                });
                break;
            case 'RemoveAll':
                $this->RemoveWhere(static function (array $m): bool
                {
                    return $m['rm'];
                });
                break;
            case 'Duration':
                if (in_array($p['s'], $this->DurationOptions(), true)) {
                    $this->SetDisplayDuration($p['s']);
                }
                break;
            default:
                throw new Exception($this->Translate('Invalid action'));
        }
    }

    /** @return array{0: array, 1: int} messages and last number of a script based message board */
    private function LegacyData(int $scriptID): array
    {
        if (!IPS_ScriptExists($scriptID)) {
            return [[], 0];
        }
        $data = [];
        $counter = 0;
        foreach (IPS_GetChildrenIDs($scriptID) as $child) {
            if (!IPS_VariableExists($child)) {
                continue;
            }
            $type = IPS_GetVariable($child)['VariableType'];
            if ($type === VARIABLETYPE_STRING) {
                $decoded = json_decode((string) GetValue($child), true);
                if (is_array($decoded) && count($decoded) > count($data) && is_array(reset($decoded)) && isset(reset($decoded)['text'])) {
                    $data = $decoded;
                }
            } elseif ($type === VARIABLETYPE_INTEGER && count(IPS_GetChildrenIDs($child)) === 0) {
                $counter = max($counter, (int) GetValue($child));
            }
        }
        return [$data, $counter];
    }

    private function ForwardingScript(): string
    {
        $id = $this->InstanceID;
        return <<<PHP
            <?php
            // MESSAGE CENTER FORWARDING – created by message list #{$id} (Meldungszentrale Visu).
            // Existing calls IPS_RunScriptWaitEx(<this script>, ['action' => …]) are forwarded to the message list.
            // Better for new scripts: MZ_AddMessage({$id}, 'Title', 'Description', 0, 3600, true, \$_IPS['SELF']);
            declare(strict_types=1);

            if ((\$_IPS['SENDER'] ?? '') !== 'RunScript' || !IPS_InstanceExists({$id})) {
                return;
            }
            switch (\$_IPS['action'] ?? '') {
                case 'add':
                    echo MZ_AddEx({$id}, (string) (\$_IPS['text'] ?? ''), (int) (\$_IPS['type'] ?? 0), (int) (\$_IPS['expires'] ?? 0), filter_var(\$_IPS['removable'] ?? false, FILTER_VALIDATE_BOOLEAN), 0);
                    break;
                case 'remove':
                    echo MZ_Remove({$id}, (int) (\$_IPS['number'] ?? -1)) ? 1 : 0;
                    break;
                case 'removeAll':
                    echo MZ_RemoveAll({$id});
                    break;
                case 'removeType':
                    echo MZ_RemoveCategory({$id}, (int) (\$_IPS['type'] ?? -1));
                    break;
            }
            PHP;
    }

    private function Store(string $title, string $text, int $category, int $expires, bool $removable, int $senderID): int
    {
        $Text = $text;
        $Category = $category;
        $Expires = $expires;
        $Removable = $removable;
        $SenderID = $senderID;
        $now = time();
        if ($Expires > 0 && $Expires < 315360000) {
            $Expires += $now;
        }
        if ($Expires > 0 && $Expires <= $now) {
            $Expires = 0; // already over when added (e.g. time() - 10): no expiry instead of deleting at once
        }
        if (!$this->Lock()) {
            return 0;
        }
        try {
            $messages = $this->LoadMessages();
            $number = $this->ReadAttributeInteger('Counter') + 1;
            $this->WriteAttributeInteger('Counter', $number);
            $messages[] = [
                'n'    => $number,
                'ts'   => $now,
                'text' => $Text,
                'cat'  => $Category,
                'exp'  => max(0, $Expires),
                'rm'   => $Removable,
                'sid'  => $SenderID,
                'ti'   => $title
            ];
            $max = max(1, $this->ReadPropertyInteger('MaxMessages'));
            if (count($messages) > $max) {
                $messages = array_slice($messages, -$max);
            }
            $this->SaveMessages($messages);
        } finally {
            $this->Unlock();
        }
        $this->UpdateDisplay();
        return $number;
    }

    private function RemoveWhere(callable $match, bool $alwaysUpdate = false): int
    {
        if (!$this->Lock()) {
            return 0;
        }
        try {
            $messages = $this->LoadMessages();
            $kept = array_values(array_filter($messages, static function (array $m) use ($match): bool
            {
                return !$match($m);
            }));
            $removed = count($messages) - count($kept);
            if ($removed > 0) {
                $this->SaveMessages($kept);
            }
        } finally {
            $this->Unlock();
        }
        if ($removed > 0 || $alwaysUpdate) {
            $this->UpdateDisplay();
        }
        return $removed;
    }

    /** Categories that the display duration does not apply to: [number => true]. */
    private function ExemptCategories(): array
    {
        $result = [];
        $rows = json_decode($this->ReadPropertyString('Categories'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && !empty($row['NoAutoDelete'])) {
                $result[(int) $row['Category']] = true;
            }
        }
        return $result;
    }

    private function LoadMessages(): array
    {
        $messages = json_decode($this->ReadAttributeString('Messages'), true);
        if (!is_array($messages)) {
            return [];
        }
        foreach ($messages as &$m) {
            $m['n'] = (int) ($m['n'] ?? 0);
            $m['ts'] = (int) ($m['ts'] ?? 0);
            $m['cat'] = (int) ($m['cat'] ?? 0);
            $m['exp'] = (int) ($m['exp'] ?? 0);
            $m['rm'] = (bool) ($m['rm'] ?? true);
            $m['sid'] = (int) ($m['sid'] ?? 0);
            $m['text'] = (string) ($m['text'] ?? '');
            $m['ti'] = (string) ($m['ti'] ?? '');
        }
        unset($m);
        return $messages;
    }

    private function SaveMessages(array $messages): void
    {
        $this->WriteAttributeString('Messages', (string) json_encode(array_values($messages), JSON_UNESCAPED_UNICODE));
    }

    private function Lock(): bool
    {
        if (IPS_SemaphoreEnter('MessageCenter' . $this->InstanceID, self::LOCK_TIMEOUT)) {
            return true;
        }
        $this->LogMessage($this->Translate('Message list is busy, change discarded'), KL_WARNING);
        return false;
    }

    private function Unlock(): void
    {
        IPS_SemaphoreLeave('MessageCenter' . $this->InstanceID);
    }

    private function DisplayData(): array
    {
        $categories = $this->CategoryMap($this->ReadPropertyString('Categories'));
        $parse = $this->ReadPropertyBoolean('ParseLeading');
        $highlight = $this->ReadPropertyBoolean('HighlightStatus');
        $duration = $this->ReadAttributeInteger('Duration');
        $exempt = $this->ExemptCategories();

        $cats = [];
        foreach ($categories as $number => $info) {
            $cats[] = ['c' => $number, 'name' => $info['name'] !== '' ? $info['name'] : (string) $number, 'col' => $info['color']];
        }
        $messages = [];
        foreach ($this->LoadMessages() as $m) {
            $text = $this->AnalyzeText($m['text'], $parse, $highlight);
            $messages[] = [
                'l'     => $this->InstanceID,
                'n'     => $m['n'],
                'ts'    => $m['ts'],
                'd'     => $text['date'] !== '' ? $text['date'] : date('d.m.Y', $m['ts']),
                't'     => $text['time'] !== '' ? $text['time'] : date('H:i:s', $m['ts']),
                's'     => $m['sid'] > 0 ? $m['sid'] : $text['sender'],
                'c'     => $m['cat'],
                'col'   => $categories[$m['cat']]['color'] ?? '#9AA0A8',
                'rm'    => $m['rm'],
                'exp'   => $this->EffectiveExpiry($m, isset($exempt[$m['cat']]) ? 0 : $duration),
                'ti'    => $m['ti'] !== '' ? $m['ti'] : $text['title'],
                'lines' => $text['lines']
            ];
        }
        $caption = trim($this->ReadPropertyString('Caption'));
        return [
            'id'       => $this->InstanceID,
            'name'     => $caption !== '' ? $caption : IPS_GetName($this->InstanceID),
            'duration' => $duration,
            'cats'     => $cats,
            'msgs'     => $messages
        ];
    }

    private function UpdateDisplay(): void
    {
        $data = $this->DisplayData();

        // next automatic deletion
        $next = 0;
        foreach ($data['msgs'] as $m) {
            if ($m['exp'] > 0 && ($next === 0 || $m['exp'] < $next)) {
                $next = $m['exp'];
            }
        }
        $this->SetTimerInterval('Cleanup', $next > 0 ? min(3600, max(1, $next - time())) * 1000 : 0);

        $this->PushView($this->ComposeView([$data], false));
        // also on unchanged count: the overview listens to updates of this variable
        $this->SetValue('Count', count($data['msgs']));
    }
}
