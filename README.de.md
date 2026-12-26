# Meldungszentrale Visu

Meldungen aus Skripten sammeln und als Kachel in der Kachel-Visualisierung anzeigen: je Thema eine **Meldungsliste**,
dazu beliebig viele **Meldungsübersichten**, die mehrere Listen in einer Kachel zusammenfassen, und auf Wunsch eine
**Lösch-Kachel**, die je Liste die Anzahl je Kategorie mit Löschknöpfen zeigt.

Erstellt mit Hilfe von KI. Keinerlei Code von Skripten auf www.symcon.de übernommen. Geprüft durch KI (Claude).
Grund-Idee von Pitti (www.wilkware.de)

[English version](README.md)

![Meldungsliste, kompakte Darstellung](docs/list-compact.png)

## Inhalt

1. [Funktionen](#funktionen)
2. [Ansichten](#ansichten)
3. [Voraussetzungen und Installation](#voraussetzungen-und-installation)
4. [Meldungsliste einrichten](#meldungsliste-einrichten)
5. [Meldungsübersicht und Lösch-Kachel einrichten](#meldungsübersicht-und-lösch-kachel-einrichten)
6. [Einheitlicher Meldungsaufbau](#einheitlicher-meldungsaufbau)
7. [Kategorien und Farben](#kategorien-und-farben)
8. [Anzeigedauer und automatisches Löschen](#anzeigedauer-und-automatisches-löschen)
9. [Bedienung in der Kachel](#bedienung-in-der-kachel)
10. [PHP-Befehle](#php-befehle)
11. [Umstieg von einer skriptbasierten Meldungsanzeige](#umstieg-von-einer-skriptbasierten-meldungsanzeige)
12. [Altes WebFront](#altes-webfront)
13. [Versionen](#versionen)

## Funktionen

- **Meldungsliste** (Instanz je Thema, z. B. System, Energie, Zutritt, Beleuchtung): nimmt Meldungen per PHP entgegen,
  speichert sie in der Instanz und zeigt sie als Kachel. Ein Timer je Liste löscht abgelaufene Meldungen – keine
  Ereignisse je Meldung.
- **Meldungsübersicht**: fasst mehrere Listen in einer Kachel zusammen, gruppiert nach Liste oder gemischt nach Zeit,
  optional gefiltert nach Kategorien (z. B. nur Fehler) und begrenzt auf die neuesten *N* Meldungen je Liste.
- **Lösch-Kachel** (Ansicht der Meldungsübersicht): je Liste eine Zeile mit Anzahl je Kategorie, Löschen je Kategorie,
  „Leeren“ je Liste und „Alle löschen“.
- **Einheitlicher Aufbau** jeder Meldung: `Datum | Uhrzeit | Absender-ID | Titel | Beschreibung`.
- **Kategorien frei einstellbar** (Nummer, Name, Farbe, beliebig viele). Statusfelder in eckigen Klammern `[EIN]`,
  `[AUS]`, `[ALARM]` … werden farbig hervorgehoben, der OK-Knopf übernimmt die Farbe des Statusfelds.
- **Anzeigedauer** bis zum automatischen Löschen in der Kachel einstellbar (1 h bis 180 Tage), einzelne Kategorien
  (z. B. Fehler) lassen sich davon ausnehmen.
- **Design**: automatisch (folgt der Visualisierung), dunkel oder hell; normale oder kompakte Darstellung; passt sich
  schmalen Kacheln an.
- **Umstieg** von einer skriptbasierten Meldungsanzeige mit Übernahme der Meldungen samt Nummern und optionaler
  Weiterleitung – bestehende Skripte müssen nicht geändert werden.
- Optional **HTML-Box für das alte WebFront**.

## Ansichten

**Meldungsliste – normale Darstellung** mit Kategorie-Chips (Filter, ✕ = Kategorie löschen), „Alle löschen“ und Zahnrad:

![Meldungsliste normal](docs/list-standard.png)

**Meldungsliste – kompakte Darstellung** (enge Zeilen, ohne Leiste, Zeilen abwechselnd hinterlegt):

![Meldungsliste kompakt](docs/list-compact.png)

**Helles Design:**

![Meldungsliste hell](docs/list-light.png)

**Meldungsübersicht** über mehrere Listen, hier gefiltert auf Fehler (rot) und höchstens 2 Meldungen je Liste:

![Meldungsübersicht](docs/overview-errors.png)

Meldungsübersicht mit geöffnetem Zahnrad: angezeigte Kategorien und Anzeigedauer (Beispieldaten, Farben ab 1.2.3)

![Kategorien über das Zahnrad wählen](docs/overview-categories.png)

**Lösch-Kachel** (Meldungsübersicht in der Ansicht „Löschen je Liste“):

![Lösch-Kachel](docs/delete-view.png)

**Anzeigedauer** (Zahnrad) – je Liste wählbar:

![Anzeigedauer](docs/settings.png)

## Voraussetzungen und Installation

- Symcon ab Version 8.2
- Im Module Store nach „Meldungszentrale Visu“ suchen und installieren.

## Meldungsliste einrichten

1. Instanz **Meldungsliste** anlegen (je Thema eine).
2. Einstellungen anpassen:

| Einstellung | Bedeutung | Standard |
|---|---|---|
| Name in Übersichten | Anzeigename der Liste in Übersicht und Lösch-Kachel (leer = Instanzname) | leer |
| Kategorien | Nummer, Name, Farbe, „Behalten (ohne Anzeigedauer)“ – siehe [Kategorien](#kategorien-und-farben) | 6 Kategorien |
| Maximale Anzahl Meldungen | darüber entfallen die ältesten | 100 |
| Neueste Meldungen oben | Sortierung | ein |
| Datum / Absender-ID anzeigen | Spalten ein-/ausblenden | ein |
| Dezente Darstellung für Datum, Uhrzeit und Skript-ID | Datum, Uhrzeit und Absender-ID klein und blass, Uhrzeit ohne Sekunden, Datum ohne Jahr (laufendes Jahr), voller Zeitstempel als Tooltip; Farbstrich auch im kompakten Design | ein |
| Datum, Uhrzeit und Absender-ID vom Textanfang übernehmen | `TT.MM.JJJJ hh:mm:ss (12345)` am Textanfang wird zu eigenen Spalten | ein |
| [TEXT] als Statusfeld anzeigen | eckige Klammern werden zu farbigen Feldern | ein |
| Kompakte Darstellung | enge Zeilen, ohne Leiste (Anzeigedauer dann über die Lösch-Kachel) | aus |
| Schriftgröße / Design | 9–24 px; automatisch, dunkel, hell | 13 px / automatisch |
| Bestätigen und Löschen erlauben | OK-Knöpfe und Löschfunktionen in der Kachel | ein |
| Zweiter Klick zum Löschen | „Sicher?“ vor dem Löschen mehrerer Meldungen | ein |
| Altes WebFront | HTML-Box-Variable mit OK-Knöpfen über WebHook | aus |

3. Die Instanz in die Kachel-Visualisierung ziehen.

Unter „Aktionen“ gibt es eine Testmeldung und „Alle Meldungen löschen“.

## Meldungsübersicht und Lösch-Kachel einrichten

1. Instanz **Meldungsübersicht** anlegen und unter „Meldungslisten“ die gewünschten Listen auswählen (Reihenfolge = Anzeigereihenfolge).
2. Einstellungen:

| Einstellung | Bedeutung | Standard |
|---|---|---|
| Ansicht | **Meldungen** oder **Löschen je Liste** (Lösch-Kachel) | Meldungen |
| Nur diese Kategorien anzeigen | z. B. `1` oder `1, 4`; leer = alle. „Alle löschen“ wirkt dann nur auf diese Kategorien. Auch in der Kachel über das Zahnrad wählbar | leer |
| Höchstens so viele Meldungen je Liste | die neuesten; 0 = alle. Der Gruppenkopf zeigt dann z. B. „2 / 8“ | 0 |
| Nach Liste gruppieren | sonst gemischt nach Zeit | ein |
| Listenname bei jeder Meldung | ohne Gruppierung | ein |
| übrige Einstellungen | wie bei der Meldungsliste | |

Für eine Lösch-Kachel einfach eine zweite Meldungsübersicht mit der Ansicht „Löschen je Liste“ anlegen.

## Einheitlicher Meldungsaufbau

Jede Meldung erscheint als

```
Datum | Uhrzeit | Absender-ID | Titel | Beschreibung
```

- **Datum/Uhrzeit**: Zeitpunkt des Eintrags.
- **Absender-ID**: Parameter `$SenderID`, z. B. `$_IPS['SELF']`.
- **Titel** (fett) und **Beschreibung**: bei `MZ_AddMessage` getrennt übergeben.
- Texte aus `MZ_Add`/`MZ_AddEx` werden automatisch zerlegt: ein `TT.MM.JJJJ hh:mm:ss (12345)` am Anfang wird zu Datum,
  Uhrzeit und Absender, der **fette Anfang** (oder ein kurzer Text vor dem ersten `[STATUS]`) wird zum Titel.
- Formatierungen in der Beschreibung: `<b>` fett, `<br>` neue Zeile (Folgezeilen kleiner), `[TEXT]` Statusfeld.
  Andere HTML-Tags werden entfernt.

## Kategorien und Farben

Das Skript übergibt eine Kategorienummer; Name und Farbe stehen in der Liste der Meldungsliste. Voreinstellung:

| Nr. | Name | Farbe |
|---|---|---|
| −1 | Info | grau |
| 0 | Ein/Aus | grün |
| 1 | Fehler | rot |
| 2 | Warnung | zitronengelb (#FFE033) |
| 3 | Automatik | blau |
| 4 | Alarm | tieforange (#FF6D00) |

Statusfelder `[…]` und OK-Knopf: `EIN/AN/ON/AKTIV/OK` grün, `AUS/OFF/INAKTIV` grau, alles andere in der Farbe der
Kategorie. Mit **„Behalten (ohne Anzeigedauer)“** wird eine Kategorie nie automatisch gelöscht (z. B. Fehler bleiben,
bis jemand OK drückt).

## Anzeigedauer und automatisches Löschen

- Das Skript kann eine Ablaufzeit mitgeben (`$Expires`: Sekunden ab jetzt oder Unix-Zeitstempel; 0 = kein Ablauf;
  eine bereits vergangene Zeit gilt als „kein Ablauf“).
- Zusätzlich lässt sich je Liste eine **Anzeigedauer** einstellen (Zahnrad in der Kachel oder `MZ_SetDisplayDuration`):
  Skript, 1 h, 6 h, 12 h, 1 Tag, 3, 7, 30, 90 oder 180 Tage. Es gilt die **kürzere** Frist; die Einstellung wirkt sofort, auch
  auf vorhandene Meldungen.
- Kategorien mit „Behalten“ sind von der Anzeigedauer ausgenommen (die Ablaufzeit des Skripts gilt weiter).

## Bedienung in der Kachel

- **OK** je Meldung: Meldung löschen (nur Meldungen, die das Skript als bestätigbar angelegt hat).
- **Kategorie-Chip** anklicken: nur diese Kategorie anzeigen; **✕** im Chip: alle Meldungen dieser Kategorie löschen.
- **Leeren** (Übersicht/Lösch-Kachel): alle Meldungen einer Liste löschen; **Alle löschen**: alle Listen der Kachel.
- **Zahnrad**: Anzeigedauer je Liste; in der Meldungsübersicht zusätzlich **angezeigte Kategorien** (Chips an/aus,
  „Alle“ = keine Einschränkung; mindestens eine bleibt gewählt). Die Auswahl wird in der Instanz gespeichert
  („Nur diese Kategorien anzeigen“) und gilt für alle Geräte.
- Löschen mehrerer Meldungen braucht einen zweiten Klick („Sicher?“), sofern eingestellt.
- Meldungen ohne OK-Knopf (`$Removable = false`) löscht nur das Skript oder der Ablauf.

## Zusammenarbeit mit Infodurchsagen

Das Modul **Infodurchsagen** (`at.castillobeham.infoannouncements`) schreibt jede geplante Sprachdurchsage auf Wunsch als
Meldung in eine Meldungsliste: Titel = Name der Durchsage, Beschreibung = gesprochener Text (bei Auffälligem mit
„– Auffällig: …“), Absender-ID = Durchsage-Instanz, Kategorie je Stufe (Info / Hinweis / auffällig, frei zuordenbar),
Anzeigedauer einstellbar, mit OK-Knopf. Einrichtung: in der Zentrale von Infodurchsagen „Meldungseintrag schreiben“
einschalten und diese Meldungsliste wählen – Details in der Doku von Infodurchsagen, Abschnitt 12.1.

## PHP-Befehle

| Befehl | Beschreibung |
|---|---|
| `int MZ_AddMessage(int $ID, string $Title, string $Description, int $Category, int $Expires, bool $Removable, int $SenderID)` | Meldung im einheitlichen Aufbau. Liefert die Meldungsnummer. |
| `int MZ_Add(int $ID, string $Text, int $Category)` | Meldung ohne Ablauf, mit OK. |
| `int MZ_AddEx(int $ID, string $Text, int $Category, int $Expires, bool $Removable, int $SenderID)` | Meldung mit allen Angaben (Text wird automatisch zerlegt). |
| `bool MZ_Remove(int $ID, int $Number)` | Eine Meldung löschen. |
| `int MZ_RemoveCategory(int $ID, int $Category)` | Alle Meldungen einer Kategorie löschen. |
| `int MZ_RemoveAll(int $ID)` | Alle Meldungen löschen. |
| `void MZ_SetDisplayDuration(int $ID, int $Seconds)` / `int MZ_GetDisplayDuration(int $ID)` | Anzeigedauer (0 = wie vom Skript). |
| `string MZ_ExportMessages(int $ID)` | Alle Meldungen als JSON (`n`, `ts`, `text`, `cat`, `exp`, `rm`, `sid`, `ti`). |
| `int MZ_ImportMessages(int $ID, string $Messages)` | Meldungen aus JSON übernehmen (Nummern bleiben erhalten). |
| `void MZU_Update(int $ID)` | Übersicht neu zeichnen. |

Beispiele:

```php
// Waschmaschine fertig: grün, 1 Stunde sichtbar, mit OK
MZ_AddMessage(12345, 'Waschmaschine', 'Programm fertig [AUS]', 0, 3600, true, $_IPS['SELF']);

// Fehler ohne Ablauf; Nummer merken und später gezielt löschen
$nr = MZ_AddMessage(12345, 'Wasserleckage', 'Keller [ALARM]<br>Sensor 3 meldet Wasser', 1, 0, true, $_IPS['SELF']);
// …
MZ_Remove(12345, $nr);
```

## Umstieg von einer skriptbasierten Meldungsanzeige

Im Konfigurationsformular der Meldungsliste („Umstieg von einer skriptbasierten Meldungsanzeige“):

1. Bisheriges Meldungsskript wählen.
2. **Meldungen übernehmen** – übernimmt die unter dem Skript gespeicherten Meldungen (JSON mit `text`, `timestamp`,
   `expires`, `removable`, `type`) samt Nummern; Skripte, die sich eine Nummer gemerkt haben, können ihre Meldung weiter löschen.
3. **Skript als Weiterleitung umschreiben** (optional, nach Bestätigung) – das Skript wird durch eine kurze Weiterleitung
   an die Liste ersetzt. Alle bestehenden Aufrufe `IPS_RunScriptWaitEx(<Skript>, ['action' => 'add' | 'remove' |
   'removeAll' | 'removeType', …])` funktionieren weiter. **Bisherigen Inhalt wiederherstellen** macht das rückgängig.

Später können die Aufrufe nach und nach auf `MZ_AddMessage` umgestellt und das Weiterleitungsskript gelöscht werden.

## Altes WebFront

Mit „HTML-Box-Variable für das alte WebFront anlegen“ legt die Instanz eine Variable *Meldungen (WebFront)* an.
Die OK- und Löschknöpfe darin rufen einen eigenen WebHook je Instanz auf (`/hook/messagecenter-<ID>`, mit Schlüssel).

## Versionen

- **1.0** – erste Version: Meldungsliste, Meldungsübersicht (inkl. Lösch-Kachel), einheitlicher Meldungsaufbau,
  Kategorien, Anzeigedauer, kompakte Darstellung, Umstiegs-Assistent, altes WebFront.
- **1.2** – Meldungsübersicht: angezeigte Kategorien in der Kachel über das Zahnrad wählbar.
- **1.2.1** – Anzeigedauer zusätzlich 90 und 180 Tage.
- **1.2.2** – Titelspalte passt sich dem längsten Titel an (einzeilig, höchstens halbe Zeilenbreite).
- **1.2.3** – neue Standardfarben: Warnung zitronengelb, Alarm tieforange (besser unterscheidbar).
- **1.2.4** – Statusfelder: Text auf allen Geräten mittig (saß auf Android-Tablets etwas zu hoch).

## Spenden

Falls dir das Modul gefällt und du dich bedanken möchtest, freue ich mich über eine kleine Spende – völlig freiwillig, ohne Anspruch auf Gegenleistung oder Support.

[☕ Spenden via PayPal](https://www.paypal.com/donate/?hosted_button_id=ZKZCWLUTWKTCQ)

## Lizenz

Kostenlos für die private, nicht kommerzielle Nutzung: [CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/) (Namensnennung, nicht kommerziell, Weitergabe unter gleichen Bedingungen). Gewerbliche Nutzung nur nach Absprache. Bereits veröffentlichte ältere Versionen bleiben unter der MIT-Lizenz.
