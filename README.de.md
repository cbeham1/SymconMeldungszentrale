# Meldungszentrale Visu

Meldungen aus Skripten sammeln und als Kachel in der Kachel-Visualisierung anzeigen – je Thema eine **Meldungsliste**,
dazu beliebig viele **Meldungsübersichten**, die mehrere Listen in einer Kachel zusammenfassen.

[English version](README.md)

## Funktionen

- **Meldungsliste** (Instanz je Thema, z. B. „System“, „Energie“, „Zutritt“): nimmt Meldungen per `MZ_Add` / `MZ_AddEx` entgegen,
  speichert sie in der Instanz und zeigt sie als Kachel.
- **Meldungsübersicht**: fasst mehrere Meldungslisten in einer Kachel zusammen (gruppiert nach Liste oder gemischt nach Zeit).
- **Kategorien frei einstellbar**: Nummer, Name und Farbe, beliebig viele. Voreingestellt: −1 Info (grau), 0 Ein/Aus (grün),
  1 Fehler (rot), 2 Warnung (gelb), 3 Automatik (blau), 4 Alarm (orange).
- **Bedienung in der Kachel**: OK je Meldung, alle Meldungen einer Kategorie löschen, Liste leeren, alle löschen
  (auf Wunsch mit zweitem Klick zur Bestätigung), Filter nach Kategorie.
- **Anzeigedauer in der Kachel** (Zahnrad; einzelne Kategorien können davon ausgenommen werden, z. B. Fehler): wie vom Skript, 1 h, 6 h, 12 h, 1 Tag, 3, 7 oder 30 Tage –
  je Liste, gilt auch für vorhandene Meldungen. Es gilt die kürzere Frist (Skript oder Einstellung).
- **Textaufbereitung**: `<b>` fett, `<br>` neue Zeile (Folgezeilen kleiner), `[TEXT]` als farbiges Statusfeld
  (EIN/AN/ON grün, AUS/OFF grau, sonst Farbe der Kategorie). Beginnt der Text mit „TT.MM.JJJJ hh:mm:ss (12345)“,
  werden Datum, Uhrzeit und Absender-ID in eigene Spalten übernommen.
- **Design**: automatisch (folgt der Visualisierung), dunkel oder hell; passt sich der Kachelbreite an.
- **Altes WebFront (optional)**: HTML-Box-Variable mit OK-Knöpfen über einen eigenen WebHook je Instanz (mit Schlüssel).
- Ablauf über einen einzigen Timer je Liste – keine Ereignisse je Meldung.

## Voraussetzungen

- Symcon ab Version 8.2

## Einrichtung

1. Im Module Store „Meldungszentrale Visu“ installieren.
2. Je Thema eine Instanz **Meldungsliste** anlegen, Kategorien nach Bedarf anpassen.
3. Optional eine Instanz **Meldungsübersicht** anlegen und die Listen auswählen.
4. Die Instanzen in die Kachel-Visualisierung ziehen.

## PHP-Befehle

| Befehl | Beschreibung |
|---|---|
| `int MZ_Add(int $ID, string $Text, int $Category)` | Meldung ohne Ablauf, mit OK. Liefert die Meldungsnummer. |
| `int MZ_AddEx(int $ID, string $Text, int $Category, int $Expires, bool $Removable, int $SenderID)` | `$Expires`: 0 = kein Ablauf, Sekunden ab jetzt (< 10 Jahre) oder Unix-Zeitstempel. `$Removable = false`: kein OK-Knopf. `$SenderID`: in der Absenderspalte (0 = keine/aus dem Text). |
| `int MZ_AddMessage(int $ID, string $Title, string $Description, int $Category, int $Expires, bool $Removable, int $SenderID)` | Meldung im einheitlichen Aufbau (siehe unten). |
| `bool MZ_Remove(int $ID, int $Number)` | Eine Meldung löschen. |
| `int MZ_RemoveCategory(int $ID, int $Category)` | Alle Meldungen einer Kategorie löschen. |
| `int MZ_RemoveAll(int $ID)` | Alle Meldungen löschen. |
| `void MZ_SetDisplayDuration(int $ID, int $Seconds)` / `int MZ_GetDisplayDuration(int $ID)` | Anzeigedauer (0 = wie vom Skript). |
| `string MZ_ExportMessages(int $ID)` | Alle Meldungen als JSON. |
| `int MZ_ImportMessages(int $ID, string $Messages)` | Meldungen aus JSON übernehmen (Felder `text`, `timestamp`, `expires`, `removable`, `category`/`type`, `number`; Meldungsnummern bleiben erhalten). |
| `void MZU_Update(int $ID)` | Übersicht neu zeichnen. |

Beispiel:

```php
$nr = MZ_AddEx(12345, '<b>Waschmaschine</b> fertig [AUS]', 0, 3600, true, $_IPS['SELF']);
```

Aktionen in der Kachel löschen nur bestätigbare Meldungen; `MZ_Remove…` aus Skripten löscht auch Meldungen ohne OK-Knopf.

## Einheitlicher Meldungsaufbau

Jede Meldung erscheint als `<Datum> <Uhrzeit> <Absender-ID> <Titel> <Beschreibung>`. Datum und Uhrzeit sind der Zeitpunkt des Eintrags, die Absender-ID ist `$SenderID` (z. B. `$_IPS['SELF']`). Mit `MZ_AddMessage` werden Titel und Beschreibung getrennt übergeben. Texte aus `MZ_Add`/`MZ_AddEx` werden automatisch zerlegt: ein `TT.MM.JJJJ hh:mm:ss (12345)` am Anfang wird zu Datum, Uhrzeit und Absender, der fette Anfang (oder ein kurzer Text vor dem ersten `[STATUS]`) wird zum Titel.

```php
MZ_AddMessage(12345, 'Waschmaschine', 'Programm fertig [AUS]', 0, 3600, true, $_IPS['SELF']);
```

## Umstieg von einer skriptbasierten Meldungsanzeige

Im Konfigurationsformular der Meldungsliste („Umstieg von einer skriptbasierten Meldungsanzeige“):

1. Bisheriges Meldungsskript wählen.
2. **Meldungen übernehmen** – übernimmt die unter dem Skript gespeicherten Meldungen (JSON mit `text`, `timestamp`, `expires`, `removable`, `type`) samt Nummern; Skripte, die sich eine Nummer gemerkt haben, können ihre Meldung weiter löschen.
3. **Skript als Weiterleitung umschreiben** (optional, nach Bestätigung) – das Skript wird durch eine kurze Weiterleitung an die Liste ersetzt. Alle bestehenden Aufrufe `IPS_RunScriptWaitEx(<Skript>, ['action' => 'add' | 'remove' | 'removeAll' | 'removeType', …])` funktionieren weiter, ohne dass andere Skripte geändert werden. **Bisherigen Inhalt wiederherstellen** macht das rückgängig.

Später können die Aufrufe nach und nach auf `MZ_AddMessage`/`MZ_AddEx` umgestellt und das Weiterleitungsskript gelöscht werden.

## Lizenz

MIT
