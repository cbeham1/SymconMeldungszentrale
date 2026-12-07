# Meldungszentrale Visu (Message Center)

Collect messages from scripts and show them as tiles in the tile visualization – one **message list** per topic,
plus any number of **message overviews** that combine several lists in one tile.

[Deutsche Version](README.de.md)

## Features

- **Message list** (one instance per topic, e.g. "System", "Energy", "Access"): receives messages via `MZ_Add` / `MZ_AddEx`,
  stores them in the instance and shows them as a tile.
- **Message overview**: combines several message lists in one tile (grouped by list or mixed by time).
- **Freely configurable categories**: number, name and colour, as many as needed. Defaults: −1 Info (grey), 0 On/Off (green),
  1 Error (red), 2 Warning (yellow), 3 Automation (blue), 4 Alarm (orange).
- **Operation in the tile**: OK per message, delete all messages of a category, clear a list, delete all
  (optionally with a second click to confirm), filter by category.
- **Display duration in the tile** (gear button; single categories can be exempted, e.g. errors): as set by the script, 1 h, 6 h, 12 h, 1 day, 3, 7 or 30 days –
  per list, also applies to existing messages. The shorter period (script or setting) wins.
- **Text formatting**: `<b>` bold, `<br>` new line (following lines smaller), `[TEXT]` as coloured status field
  (ON/EIN/AN green, OFF/AUS grey, otherwise the category colour). If the text starts with "dd.mm.yyyy hh:mm:ss (12345)",
  date, time and sender ID are shown in their own columns.
- **Design**: automatic (follows the visualization), dark or light; adapts to the tile width.
- **Legacy WebFront (optional)**: HTML box variable with OK buttons via an own WebHook per instance (with key).
- Expiry via a single timer per list – no events per message.

## Requirements

- Symcon 8.2 or newer

## Setup

1. Install "Meldungszentrale Visu" from the Module Store.
2. Create one **Message List** instance per topic and adjust the categories.
3. Optionally create a **Message Overview** instance and select the lists.
4. Drag the instances into the tile visualization.

## PHP functions

| Function | Description |
|---|---|
| `int MZ_Add(int $ID, string $Text, int $Category)` | Message without expiry, with OK. Returns the message number. |
| `int MZ_AddEx(int $ID, string $Text, int $Category, int $Expires, bool $Removable, int $SenderID)` | `$Expires`: 0 = no expiry, seconds from now (< 10 years) or Unix timestamp. `$Removable = false`: no OK button. `$SenderID`: shown in the sender column (0 = none/from the text). |
| `int MZ_AddMessage(int $ID, string $Title, string $Description, int $Category, int $Expires, bool $Removable, int $SenderID)` | Message in the uniform structure (see below). |
| `bool MZ_Remove(int $ID, int $Number)` | Delete one message. |
| `int MZ_RemoveCategory(int $ID, int $Category)` | Delete all messages of a category. |
| `int MZ_RemoveAll(int $ID)` | Delete all messages. |
| `void MZ_SetDisplayDuration(int $ID, int $Seconds)` / `int MZ_GetDisplayDuration(int $ID)` | Display duration (0 = as set by the script). |
| `string MZ_ExportMessages(int $ID)` | All messages as JSON. |
| `int MZ_ImportMessages(int $ID, string $Messages)` | Import messages from JSON (fields `text`, `timestamp`, `expires`, `removable`, `category`/`type`, `number`; message numbers are kept). |
| `void MZU_Update(int $ID)` | Redraw the overview. |

Example:

```php
$nr = MZ_AddEx(12345, '<b>Washing machine</b> finished [OFF]', 0, 3600, true, $_IPS['SELF']);
```

Actions in the tile only delete confirmable messages; `MZ_Remove…` from scripts also deletes messages without OK button.

## Uniform message structure

Every message is shown as `<date> <time> <sender ID> <title> <description>`. Date and time are the moment the message was added, the sender ID is `$SenderID` (e.g. `$_IPS['SELF']`). With `MZ_AddMessage` title and description are passed separately. Texts from `MZ_Add`/`MZ_AddEx` are split automatically: a leading `dd.mm.yyyy hh:mm:ss (12345)` is taken as date, time and sender, the bold beginning (or a short text in front of the first `[STATUS]`) becomes the title.

```php
MZ_AddMessage(12345, 'Washing machine', 'Programme finished [OFF]', 0, 3600, true, $_IPS['SELF']);
```

## Switching from a script based message board

In the configuration form of a message list ("Switching from a script based message board"):

1. Select the previous message script.
2. **Take over messages** – imports the messages stored below that script (JSON with `text`, `timestamp`, `expires`, `removable`, `type`) including their numbers, so scripts that stored a number can still remove their message.
3. **Rewrite script as forwarding** (optional, after confirmation) – the script is replaced by a short forwarding to the list. All existing calls `IPS_RunScriptWaitEx(<script>, ['action' => 'add' | 'remove' | 'removeAll' | 'removeType', …])` keep working without changing any other script. **Restore previous content** undoes it.

Later the calls can be changed step by step to `MZ_AddMessage`/`MZ_AddEx`; then the forwarding script can be deleted.

## License

MIT
