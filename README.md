# Meldungszentrale Visu (Message Center Visu)

Collect messages from scripts and show them as tiles in the tile visualization: one **message list** per topic, any
number of **message overviews** that combine several lists in one tile, and optionally a **delete tile** that shows the
number per category of every list with delete buttons.

[Deutsche Version](README.de.md) – the screenshots show the German user interface.

![Message list, compact design](docs/list-compact.png)

## Contents

1. [Features](#features)
2. [Views](#views)
3. [Requirements and installation](#requirements-and-installation)
4. [Setting up a message list](#setting-up-a-message-list)
5. [Setting up a message overview and the delete tile](#setting-up-a-message-overview-and-the-delete-tile)
6. [Uniform message structure](#uniform-message-structure)
7. [Categories and colours](#categories-and-colours)
8. [Display duration and automatic deletion](#display-duration-and-automatic-deletion)
9. [Operation in the tile](#operation-in-the-tile)
10. [PHP functions](#php-functions)
11. [Switching from a script based message board](#switching-from-a-script-based-message-board)
12. [Legacy WebFront](#legacy-webfront)
13. [Versions](#versions)

## Features

- **Message list** (one instance per topic, e.g. system, energy, access, lighting): receives messages via PHP, stores
  them in the instance and shows them as a tile. One timer per list removes expired messages – no events per message.
- **Message overview**: combines several lists in one tile, grouped by list or mixed by time, optionally filtered by
  categories (e.g. errors only) and limited to the newest *N* messages per list.
- **Delete tile** (view of the message overview): one row per list with the number per category, delete per category,
  "clear" per list and "delete all".
- **Uniform structure** of every message: `date | time | sender ID | title | description`.
- **Freely configurable categories** (number, name, colour, as many as needed). Status fields in square brackets
  `[ON]`, `[OFF]`, `[ALARM]` … are highlighted in colour, the OK button takes the colour of the status field.
- **Display duration** until automatic deletion adjustable in the tile (1 h to 180 days); single categories (e.g. errors)
  can be exempted.
- **Design**: automatic (follows the visualization), dark or light; normal or compact; adapts to narrow tiles.
- **Switching** from a script based message board: messages are taken over including their numbers, an optional
  forwarding keeps existing scripts working unchanged.
- Optional **HTML box for the legacy WebFront**.

## Views

**Message list – normal design** with category chips (filter, ✕ = delete category), "delete all" and gear button:

![Message list normal](docs/list-standard.png)

**Message list – compact design** (narrow rows, no toolbar, alternating row background):

![Message list compact](docs/list-compact.png)

**Light design:**

![Message list light](docs/list-light.png)

**Message overview** of several lists, here filtered to errors (red) and at most 2 messages per list:

![Message overview](docs/overview-errors.png)

Message overview with the gear opened: categories shown and display duration (example data, colors from 1.2.3)

![Select categories via the gear button](docs/overview-categories.png)

**Delete tile** (message overview in view "delete per list"):

![Delete tile](docs/delete-view.png)

**Display duration** (gear button) – per list:

![Display duration](docs/settings.png)

## Requirements and installation

- Symcon 8.2 or newer
- Search the Module Store for "Meldungszentrale Visu" / "Message Center Visu" and install it.

## Setting up a message list

1. Create a **Message List** instance (one per topic).
2. Adjust the settings:

| Setting | Meaning | Default |
|---|---|---|
| Name in overviews | name of the list in overview and delete tile (empty = instance name) | empty |
| Categories | number, name, colour, "keep (no display duration)" – see [categories](#categories-and-colours) | 6 categories |
| Maximum number of messages | the oldest are dropped beyond | 100 |
| Newest messages on top | sort order | on |
| Show date / sender ID | show or hide columns | on |
| Subtle display of date, time and script ID | date, time and sender ID small and faded, time without seconds, date without year (current year), full time stamp as tooltip; colour stripe also in the compact design | on |
| Take date, time and sender ID from the beginning of the text | `dd.mm.yyyy hh:mm:ss (12345)` at the beginning becomes own columns | on |
| Show [TEXT] as status field | square brackets become coloured fields | on |
| Compact design | narrow rows, no toolbar (display duration then via the delete tile) | off |
| Font size / design | 9–24 px; automatic, dark, light | 13 px / automatic |
| Allow confirming and deleting | OK buttons and delete functions in the tile | on |
| Second click for deleting | "Sure?" before deleting several messages | on |
| Legacy WebFront | HTML box variable with OK buttons via WebHook | off |

3. Drag the instance into the tile visualization.

The actions offer a test message and "delete all messages".

## Setting up a message overview and the delete tile

1. Create a **Message Overview** instance and select the lists under "Message lists" (order = display order).
2. Settings:

| Setting | Meaning | Default |
|---|---|---|
| View | **Messages** or **Delete per list** (delete tile) | Messages |
| Show only these categories | e.g. `1` or `1, 4`; empty = all. "Delete all" then only affects these categories. Can also be selected in the tile via the gear button | empty |
| At most this many messages per list | the newest; 0 = all. The group header then shows e.g. "2 / 8" | 0 |
| Group by list | otherwise mixed by time | on |
| Show list name with each message | without grouping | on |
| other settings | as for the message list | |

For a delete tile simply create a second message overview with view "Delete per list".

## Uniform message structure

Every message is shown as

```
date | time | sender ID | title | description
```

- **Date/time**: moment the message was added.
- **Sender ID**: parameter `$SenderID`, e.g. `$_IPS['SELF']`.
- **Title** (bold) and **description**: passed separately with `MZ_AddMessage`.
- Texts from `MZ_Add`/`MZ_AddEx` are split automatically: a leading `dd.mm.yyyy hh:mm:ss (12345)` becomes date, time
  and sender, the **bold beginning** (or a short text in front of the first `[STATUS]`) becomes the title.
- Formatting in the description: `<b>` bold, `<br>` new line (following lines smaller), `[TEXT]` status field.
  Other HTML tags are removed.

## Categories and colours

The script passes a category number; name and colour are defined in the list of the message list. Defaults:

| No. | Name | Colour |
|---|---|---|
| −1 | Info | grey |
| 0 | On/Off | green |
| 1 | Error | red |
| 2 | Warning | lemon yellow (#FFE033) |
| 3 | Automation | blue |
| 4 | Alarm | deep orange (#FF6D00) |

Status fields `[…]` and OK button: `ON/EIN/AN/ACTIVE/OK` green, `OFF/AUS/INACTIVE` grey, everything else in the
category colour. With **"keep (no display duration)"** a category is never deleted automatically (e.g. errors stay
until someone presses OK).

## Display duration and automatic deletion

- The script can pass an expiry (`$Expires`: seconds from now or Unix timestamp; 0 = no expiry; a time already past
  means no expiry).
- In addition a **display duration** can be set per list (gear button in the tile or `MZ_SetDisplayDuration`):
  script, 1 h, 6 h, 12 h, 1 day, 3, 7, 30, 90 or 180 days. The **shorter** period wins; the setting applies at once, also to
  existing messages.
- Categories with "keep" are exempt from the display duration (the script's expiry still applies).

## Operation in the tile

- **OK** per message: delete the message (only messages the script added as confirmable).
- Click a **category chip**: show only this category; **✕** in the chip: delete all messages of this category.
- **Clear** (overview/delete tile): delete all messages of one list; **Delete all**: all lists of the tile.
- **Gear button**: display duration per list; in the message overview also the **categories shown** (chips on/off,
  "All" = no restriction; at least one stays selected). The selection is stored in the instance
  ("Show only these categories") and applies to all devices.
- Deleting several messages needs a second click ("Sure?") if configured.
- Messages without OK button (`$Removable = false`) are only removed by the script or by expiry.

## Working with Info Announcements

The module **Info Announcements** (`at.castillobeham.infoannouncements`) can write every scheduled announcement as a
message into a message list: title = name of the announcement, description = spoken text (with "– Notice: …" for
alerts), sender ID = announcement instance, category per severity, adjustable display duration, OK button. Setup: switch
on "Write message entry" in the gateway of Info Announcements and select this list (section 12.1 of its documentation).

## PHP functions

| Function | Description |
|---|---|
| `int MZ_AddMessage(int $ID, string $Title, string $Description, int $Category, int $Expires, bool $Removable, int $SenderID)` | Message in the uniform structure. Returns the message number. |
| `int MZ_Add(int $ID, string $Text, int $Category)` | Message without expiry, with OK. |
| `int MZ_AddEx(int $ID, string $Text, int $Category, int $Expires, bool $Removable, int $SenderID)` | Message with all details (text is split automatically). |
| `bool MZ_Remove(int $ID, int $Number)` | Delete one message. |
| `int MZ_RemoveCategory(int $ID, int $Category)` | Delete all messages of a category. |
| `int MZ_RemoveAll(int $ID)` | Delete all messages. |
| `void MZ_SetDisplayDuration(int $ID, int $Seconds)` / `int MZ_GetDisplayDuration(int $ID)` | Display duration (0 = as set by the script). |
| `string MZ_ExportMessages(int $ID)` | All messages as JSON (`n`, `ts`, `text`, `cat`, `exp`, `rm`, `sid`, `ti`). |
| `int MZ_ImportMessages(int $ID, string $Messages)` | Import messages from JSON (numbers are kept). |
| `void MZU_Update(int $ID)` | Redraw the overview. |

Examples:

```php
// washing machine finished: green, visible for 1 hour, with OK
MZ_AddMessage(12345, 'Washing machine', 'Programme finished [OFF]', 0, 3600, true, $_IPS['SELF']);

// error without expiry; keep the number and remove the message later
$nr = MZ_AddMessage(12345, 'Water leak', 'Basement [ALARM]<br>Sensor 3 reports water', 1, 0, true, $_IPS['SELF']);
// …
MZ_Remove(12345, $nr);
```

## Switching from a script based message board

In the configuration form of a message list ("Switching from a script based message board"):

1. Select the previous message script.
2. **Take over messages** – imports the messages stored below that script (JSON with `text`, `timestamp`, `expires`,
   `removable`, `type`) including their numbers, so scripts that stored a number can still remove their message.
3. **Rewrite script as forwarding** (optional, after confirmation) – the script is replaced by a short forwarding to the
   list. All existing calls `IPS_RunScriptWaitEx(<script>, ['action' => 'add' | 'remove' | 'removeAll' | 'removeType',
   …])` keep working. **Restore previous content** undoes it.

Later the calls can be changed step by step to `MZ_AddMessage`; then the forwarding script can be deleted.

## Legacy WebFront

With "Create HTML box variable for the legacy WebFront" the instance creates a variable *Messages (WebFront)*. Its OK
and delete buttons call an own WebHook per instance (`/hook/messagecenter-<ID>`, with key).

## Versions

- **1.0** – first release: message list, message overview (including delete tile), uniform message structure,
  categories, display duration, compact design, switching assistant, legacy WebFront.
- **1.2** – message overview: categories shown can be selected in the tile via the gear button.
- **1.2.1** – display duration additionally 90 and 180 days.
- **1.2.2** – title column adapts to the longest title (single line, at most half of the row width).
- **1.2.3** – new default colors: warning lemon yellow, alarm deep orange (easier to tell apart).
- **1.2.4** – status fields: text vertically centered on every device (was slightly too high on Android tablets).

## Donation

If you like the module and want to say thanks, I'd be happy about a small donation – completely voluntary, with no claim to anything in return or to support.

[☕ Donate via PayPal](https://www.paypal.com/donate/?hosted_button_id=ZKZCWLUTWKTCQ)

## License

Free for private, non-commercial use: [CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/) (attribution, non-commercial, share alike). Commercial use only by arrangement with the author. Versions released before this change remain available under the MIT License.
