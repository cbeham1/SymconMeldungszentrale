<?php

declare(strict_types=1);

/**
 * Shared code of the Message Center modules (message list and overview):
 * text analysis, categories, tile data, legacy WebFront HTML and the WebHook.
 */
trait MessageCenterCommon
{
    /** Display durations offered in the tile (seconds, 0 = as set by the script). */
    protected function DurationOptions(): array
    {
        return [0, 3600, 21600, 43200, 86400, 259200, 604800, 2592000, 7776000, 15552000];
    }

    protected static function DefaultCategories(): array
    {
        return [
            ['Category' => -1, 'Name' => 'Info', 'Color' => 0x9AA0A8],
            ['Category' => 0, 'Name' => 'On/Off', 'Color' => 0x74DBC5],
            ['Category' => 1, 'Name' => 'Error', 'Color' => 0xF35A2C],
            ['Category' => 2, 'Name' => 'Warning', 'Color' => 0xFFC107],
            ['Category' => 3, 'Name' => 'Automation', 'Color' => 0x11A0F3],
            ['Category' => 4, 'Name' => 'Alarm', 'Color' => 0xFF9800]
        ];
    }

    /** Category property (JSON list) -> [number => ['name' => …, 'color' => '#RRGGBB']] sorted by number. */
    protected function CategoryMap(string $json): array
    {
        $map = [];
        $rows = json_decode($json, true);
        if (!is_array($rows)) {
            $rows = self::DefaultCategories();
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['Category'])) {
                continue;
            }
            $map[(int) $row['Category']] = [
                'name'  => trim((string) ($row['Name'] ?? '')),
                'color' => $this->ColorToHex($row['Color'] ?? -1)
            ];
        }
        ksort($map);
        return $map;
    }

    protected function ColorToHex(mixed $color): string
    {
        if (is_string($color) && preg_match('~^#?([0-9a-fA-F]{6})$~', $color, $m)) {
            return '#' . strtoupper($m[1]);
        }
        if (is_numeric($color) && (int) $color >= 0) {
            return sprintf('#%06X', ((int) $color) & 0xFFFFFF);
        }
        return '#9AA0A8';
    }

    /**
     * Splits a message text into display lines.
     * Supported markup: <br> (line break), <b>/<strong> (bold); all other tags are removed.
     * Optionally a leading "dd.mm.yyyy hh:mm[:ss] [(]12345[)]" is taken as date, time and sender ID,
     * and [TEXT] in square brackets becomes a status field.
     *
     * @return array{date: string, time: string, sender: int, lines: array}
     */
    protected function AnalyzeText(string $text, bool $parseLeading, bool $highlight): array
    {
        $bold = "\x01";
        $plain = "\x02";
        $s = (string) preg_replace('~<br\s*/?>~i', "\n", $text);
        $s = (string) preg_replace('~<(?:b|strong)(?:\s[^>]*)?>~i', $bold, $s);
        $s = (string) preg_replace('~</(?:b|strong)\s*>~i', $plain, $s);
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace(["\r\n", "\r"], "\n", $s);

        $result = ['date' => '', 'time' => '', 'sender' => 0, 'title' => '', 'lines' => []];
        $isBold = false;
        if ($parseLeading) {
            $sep = '[\s\x01\x02]';
            $pattern = '~^' . $sep . '*(\d{1,2}\.\d{1,2}\.\d{2,4})' . $sep . '+(\d{1,2}:\d{2}(?::\d{2})?)'
                . '(?:' . $sep . '*\((\d{5})\)|' . $sep . '+(\d{5})(?=' . $sep . '))?~';
            if (preg_match($pattern, $s, $m)) {
                $result['date'] = $m[1];
                $result['time'] = $m[2];
                $result['sender'] = (int) (($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? 0));
                $isBold = $this->EndsBold($m[0]);
                $s = substr($s, strlen($m[0]));
            }
        }

        if ($highlight) {
            $s = (string) preg_replace_callback('~\[([^\[\]\n]{1,160})\]~u', function (array $m): string
            {
                $inner = trim(str_replace(["\x01", "\x02"], '', $m[1]));
                if ($inner === '') {
                    return $m[0];
                }
                $tail = '';
                if (strpbrk($m[1], "\x01\x02") !== false) {
                    $tail = $this->EndsBold($m[1]) ? "\x01" : "\x02";
                }
                return "\x03" . $inner . "\x04" . $tail;
            }, $s);
        }

        $lines = [];
        $line = [];
        $inStatus = false;
        foreach (preg_split('~([\x01\x02\x03\x04\n])~', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $token) {
            switch ($token) {
                case '':
                    break;
                case "\x01":
                    $isBold = true;
                    break;
                case "\x02":
                    $isBold = false;
                    break;
                case "\x03":
                    $inStatus = true;
                    break;
                case "\x04":
                    $inStatus = false;
                    break;
                case "\n":
                    $lines[] = $line;
                    $line = [];
                    break;
                default:
                    if ($inStatus) {
                        $line[] = ['k' => 'p', 'v' => preg_match('~^.{0,160}~us', $token, $cut) ? $cut[0] : $token, 's' => $this->StatusKind($token)];
                    } else {
                        $line[] = ['k' => $isBold ? 'b' : 't', 'v' => $token];
                    }
            }
        }
        $lines[] = $line;

        foreach ($lines as $segments) {
            $clean = [];
            foreach ($segments as $seg) {
                if ($seg['k'] !== 'p') {
                    $seg['v'] = (string) preg_replace('~\s+~u', ' ', $seg['v']);
                    if (trim($seg['v']) === '') {
                        $seg['k'] = 't';
                    }
                    $last = count($clean) - 1;
                    if ($last >= 0 && $clean[$last]['k'] === $seg['k']) {
                        $clean[$last]['v'] .= $seg['v'];
                        continue;
                    }
                }
                $clean[] = $seg;
            }
            $last = count($clean) - 1;
            if ($last >= 0) {
                if ($clean[0]['k'] !== 'p') {
                    $clean[0]['v'] = ltrim($clean[0]['v']);
                }
                if ($clean[$last]['k'] !== 'p') {
                    $clean[$last]['v'] = rtrim($clean[$last]['v']);
                }
            }
            $clean = array_values(array_filter($clean, static function (array $seg): bool
            {
                return $seg['v'] !== '';
            }));
            if (count($clean) > 0) {
                $result['lines'][] = $clean;
            }
        }
        $this->SplitTitle($result);
        return $result;
    }

    /**
     * Uniform structure <date> <time> <sender> <title> <description>: the title is the bold beginning of the
     * first line or, without bold text, a short text in front of the first status field.
     */
    protected function SplitTitle(array &$result): void
    {
        if (count($result['lines']) === 0) {
            return;
        }
        $first = $result['lines'][0];
        $title = '';
        $take = 0;
        if ($first[0]['k'] === 'b') {
            $title = trim($first[0]['v']);
            $take = 1;
        } else {
            $text = '';
            foreach ($first as $i => $seg) {
                if ($seg['k'] === 'p') {
                    if ($i > 0 && strlen(trim($text)) <= 40) {
                        $title = trim($text);
                        $take = $i;
                    }
                    break;
                }
                $text .= $seg['v'];
            }
        }
        if (preg_match('~^\((\d{5})\)\s*(.*)$~s', $title, $m)) {
            if ($result['sender'] === 0) {
                $result['sender'] = (int) $m[1];
            }
            $title = trim($m[2]);
        }
        if ($title === '' || strlen($title) > 80) {
            return;
        }
        $result['title'] = $title;
        $rest = array_slice($first, $take);
        if (count($rest) > 0 && $rest[0]['k'] !== 'p') {
            $rest[0]['v'] = ltrim($rest[0]['v']);
            if ($rest[0]['v'] === '') {
                array_shift($rest);
            }
        }
        if (count($rest) > 0) {
            $result['lines'][0] = $rest;
        } else {
            array_shift($result['lines']);
        }
    }

    protected function EndsBold(string $text): bool
    {
        $on = strrpos($text, "\x01");
        $off = strrpos($text, "\x02");
        return $on !== false && ($off === false || $on > $off);
    }

    protected function StatusKind(string $text): string
    {
        $value = strtoupper(trim($text));
        if (in_array($value, ['EIN', 'AN', 'ON', 'AKTIV', 'ACTIVE', 'OK'], true)) {
            return 'on';
        }
        if (in_array($value, ['AUS', 'OFF', 'INAKTIV', 'INACTIVE'], true)) {
            return 'off';
        }
        return '';
    }

    /** Effective expiry of a stored message (0 = never) considering the display duration of the list. */
    protected function EffectiveExpiry(array $message, int $duration): int
    {
        $expiry = (int) ($message['exp'] ?? 0);
        if ($duration > 0) {
            $limit = (int) ($message['ts'] ?? 0) + $duration;
            $expiry = $expiry > 0 ? min($expiry, $limit) : $limit;
        }
        return $expiry;
    }

    protected function DurationLabel(int $seconds): string
    {
        if ($seconds <= 0) {
            return $this->Translate('Script');
        }
        if ($seconds % 86400 === 0) {
            return ($seconds / 86400) . ' ' . $this->Translate('d');
        }
        return round($seconds / 3600) . ' h';
    }

    /** Builds the data for tile and legacy HTML from the display data of one or more lists. */
    protected function ComposeView(array $lists, bool $overview): array
    {
        $categories = [];
        $messages = [];
        $listInfo = [];
        foreach ($lists as $list) {
            $listInfo[] = [
                'id'       => (int) $list['id'],
                'name'     => (string) $list['name'],
                'duration' => (int) $list['duration'],
                'count'    => (int) ($list['total'] ?? count($list['msgs']))
            ];
            foreach ($list['cats'] as $cat) {
                if (!isset($categories[$cat['c']])) {
                    $categories[$cat['c']] = $cat;
                }
            }
            foreach ($list['msgs'] as $message) {
                $message['ln'] = (string) $list['name'];
                $messages[] = $message;
            }
        }
        ksort($categories);
        $newest = $this->ReadPropertyBoolean('NewestFirst');
        usort($messages, static function (array $a, array $b) use ($newest): int
        {
            $cmp = [$a['ts'], $a['l'], $a['n']] <=> [$b['ts'], $b['l'], $b['n']];
            return $newest ? -$cmp : $cmp;
        });

        $durations = [];
        foreach ($this->DurationOptions() as $seconds) {
            $durations[] = [$seconds, $this->DurationLabel($seconds)];
        }

        return [
            'ov'     => $overview,
            'mode'   => $overview ? $this->ReadPropertyInteger('View') : 0,
            'compact'=> !$overview && $this->ReadPropertyBoolean('Compact'),
            'group'  => $overview && $this->ReadPropertyBoolean('GroupByList'),
            'lname'  => $overview && $this->ReadPropertyBoolean('ShowListName'),
            'theme'  => $this->ReadPropertyInteger('Theme'),
            'font'   => max(9, min(24, $this->ReadPropertyInteger('FontSize'))),
            'date'   => $this->ReadPropertyBoolean('ShowDate'),
            'sender' => $this->ReadPropertyBoolean('ShowSender'),
            'subtle' => $this->ReadPropertyBoolean('SubtleMeta'),
            'del'    => $this->ReadPropertyBoolean('AllowDelete'),
            'confirm'=> $this->ReadPropertyBoolean('ConfirmDelete'),
            'lists'  => $listInfo,
            'cats'   => array_values($categories),
            'msgs'   => $messages,
            'durs'   => $durations,
            'L'      => [
                'ok'       => $this->Translate('OK'),
                'sure'     => $this->Translate('Sure?'),
                'all'      => $this->Translate('Delete all'),
                'clear'    => $this->Translate('Clear'),
                'none'     => $this->Translate('No messages'),
                'duration' => $this->Translate('Display duration before automatic deletion'),
                'durshort' => $this->Translate('Display duration'),
                'settings' => $this->Translate('Settings'),
                'filter'   => $this->Translate('Show only this category'),
                'delcat'   => $this->Translate('Delete all messages of this category')
            ]
        ];
    }

    protected function TileHtml(array $view): string
    {
        $json = (string) json_encode($view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        return str_replace('/*__DATA__*/null', $json, (string) file_get_contents(__DIR__ . '/tile.html'));
    }

    protected function PushView(array $view): void
    {
        $this->UpdateVisualizationValue((string) json_encode($view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($this->ReadPropertyBoolean('LegacyWebFront')) {
            $this->SetValue('HTML', $this->LegacyHtml($view));
        }
    }

    // ---------------------------------------------------------------- legacy WebFront (optional)

    protected function HookPath(): string
    {
        return 'messagecenter-' . $this->InstanceID;
    }

    protected function ConfigureHook(bool $enable): void
    {
        if ($enable) {
            if ($this->ReadAttributeString('HookSecret') === '') {
                $this->WriteAttributeString('HookSecret', bin2hex(random_bytes(12)));
            }
            $this->RegisterHook($this->HookPath());
            return;
        }
        try {
            $this->UnregisterHook($this->HookPath());
        } catch (Throwable $e) {
            // not registered
        }
    }

    protected function ProcessHookData(): void
    {
        $query = $_GET;
        if (count($query) === 0 && isset($_SERVER['REQUEST_URI'])) {
            parse_str((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
        }
        $secret = $this->ReadAttributeString('HookSecret');
        if (!$this->ReadPropertyBoolean('LegacyWebFront') || $secret === '' || !hash_equals($secret, (string) ($query['k'] ?? ''))) {
            echo 'Forbidden';
            return;
        }
        $this->HandleAction((string) ($query['a'] ?? ''), [
            'l' => (int) ($query['l'] ?? 0),
            'n' => (int) ($query['n'] ?? 0),
            'c' => (int) ($query['c'] ?? 0),
            's' => (int) ($query['s'] ?? 0)
        ]);
        echo 'OK';
    }

    protected function LegacyHtml(array $view): string
    {
        $esc = static function (string $text): string
        {
            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $url = '/hook/' . $this->HookPath() . '?k=' . $this->ReadAttributeString('HookSecret');
        $click = static function (string $query, bool $hideRow) use ($url): string
        {
            return ' onclick="var x=new XMLHttpRequest();x.open(\'GET\',\'' . $url . '&' . $query . '&t=\'+Date.now());x.send();'
                . ($hideRow ? 'this.closest(\'tr\').style.display=\'none\';' : '') . 'return false;"';
        };
        $L = $view['L'];

        $html = '<style>.mcw{width:100%;border-collapse:collapse;font:13px -apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:inherit}'
            . '.mcw td{padding:4px 5px;vertical-align:top;border-bottom:1px solid rgba(128,128,128,.2)}'
            . '.mcw .m{white-space:nowrap;opacity:.8}.mcw .s{white-space:nowrap;font-weight:700}'
            . '.mcw .p{display:inline-block;font-weight:700;padding:0 6px;margin:0 2px;border-radius:5px}'
            . '.mcw a.b{display:inline-block;padding:1px 9px;border:1px solid currentColor;border-radius:10px;color:inherit;text-decoration:none;white-space:nowrap}'
            . '.mcw .d{opacity:.85;font-size:12px}.mcw .h td{border:none;padding:6px 5px}</style>';
        $html .= '<table class="mcw">';

        $head = '';
        if ($view['del'] && count($view['msgs']) > 0) {
            foreach ($view['cats'] as $cat) {
                $count = count(array_filter($view['msgs'], static function (array $m) use ($cat): bool
                {
                    return $m['c'] === $cat['c'] && $m['rm'];
                }));
                if ($count > 0) {
                    $head .= '<a class="b" href="#" style="border-color:' . $cat['col'] . '" title="' . $esc($L['delcat']) . '"'
                        . $click('a=RemoveCategory&c=' . $cat['c'], false) . '>' . $esc($cat['name']) . ' ' . $count . ' ✕</a> ';
                }
            }
            $head .= '<a class="b" href="#"' . $click('a=RemoveAll', false) . '>' . $esc($L['all']) . '</a>';
            $html .= '<tr class="h"><td colspan="5">' . $head . '</td></tr>';
        }
        if (count($view['msgs']) === 0) {
            $html .= '<tr><td colspan="5">' . $esc($L['none']) . '</td></tr>';
        }
        foreach ($view['msgs'] as $m) {
            $body = '';
            foreach ($m['lines'] as $i => $line) {
                $part = '';
                foreach ($line as $seg) {
                    if ($seg['k'] === 'p') {
                        $color = $seg['s'] === 'on' ? '#2FB35A' : ($seg['s'] === 'off' ? '#6B717C' : $m['col']);
                        $part .= '<span class="p" style="background:' . $color . '55;border:1px solid ' . $color . '">' . $esc($seg['v']) . '</span>';
                    } elseif ($seg['k'] === 'b') {
                        $part .= '<b>' . $esc($seg['v']) . '</b>';
                    } else {
                        $part .= $esc($seg['v']);
                    }
                }
                $body .= $i === 0 ? $part : '<div class="d">' . $part . '</div>';
            }
            if ($view['lname']) {
                $body .= ' <span class="m">· ' . $esc($m['ln']) . '</span>';
            }
            if ($m['ti'] !== '') {
                $body = '<b>' . $esc($m['ti']) . '</b> ' . $body;
            }
            $html .= '<tr style="box-shadow:inset 3px 0 0 ' . $m['col'] . '">'
                . '<td class="m">' . ($view['date'] ? $esc($m['d']) . ' ' : '') . $esc($m['t']) . '</td>'
                . '<td class="s">' . ($view['sender'] && $m['s'] > 0 ? $m['s'] : '') . '</td>'
                . '<td>' . $body . '</td>'
                . '<td style="text-align:right">'
                . ($view['del'] && $m['rm'] ? '<a class="b" href="#"' . $click('a=Remove&l=' . $m['l'] . '&n=' . $m['n'], true) . '>✓ ' . $esc($L['ok']) . '</a>' : '')
                . '</td></tr>';
        }
        return $html . '</table>';
    }

    /** Decodes the value of a tile action (JSON string or array). */
    protected function ActionParameters(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            $value = [];
        }
        return [
            'l' => (int) ($value['l'] ?? 0),
            'n' => (int) ($value['n'] ?? 0),
            'c' => (int) ($value['c'] ?? 0),
            's' => (int) ($value['s'] ?? 0)
        ];
    }
}
