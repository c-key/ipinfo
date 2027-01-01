# Architektur, Sicherheit und Datenschutz

```mermaid
flowchart LR
    client[Client] --> page[public/index.html] --> api
    client --> api[public/api.php] --> limit[(data/limits)]
    api --> dns[Reverse-DNS]
    api --> lists[(data/lists)]
    cron[Cron] --> update[bin/update-data.php] --> lists
    update --> sources[DB-IP, Tor, VPN-Listen, Apple]
```

## Schichten

| Ordner | Inhalt | Darf nutzen |
| --- | --- | --- |
| `src/Domain` | `IpAddress` liest und prüft Adressen, `UserAgent` erkennt Browser, Betriebssystem und Gerät | nichts |
| `src/Application` | `DescribeClient`, `InspectAddress` und die Ports `HostnameLookup`, `LocationLookup`, `AddressList`, `RequestLimit` | Domain |
| `src/Infrastructure` | DNS, Standortdatenbank, Adresslisten samt Download, Anfragegrenze mit Dateien | Application, Domain, `maxmind-db/reader` |
| `src/Presentation` | Zugriff auf `$_SERVER`, Gruppierung der Kopfzeilen, HTTP-Antwort | Application, Domain |

`public/api.php` und `bin/update-data.php` verbinden die Schichten. Deptrac prüft die Regeln. Eine weitere Adressliste braucht einen Eintrag in `DataUpdate::LISTS` und einen in `public/api.php`.

## Entscheidungen

| Entscheidung | Grund |
| --- | --- |
| Ein Laufzeitpaket, `maxmind-db/reader` | Es liest das Format der Standortdatenbank und hat selbst keine Abhängigkeiten. Für zwei Routen lohnt sich kein Framework. |
| Standort und Listen als Dateien auf dem Server | Kein fremder Dienst erfährt die Adresse eines Besuchers. |
| Listen als sortierte Binärdatei | Eine Suche liest wenige Datensätze statt der ganzen Liste. Standort, Provider und vier Listen brauchen zusammen etwa 1 bis 4 ms. |
| Zwei VPN-Listen | X4BNet kannte am 31.12.2026 nur 7.962 von 14.138 Servern, die sieben VPN-Anbieter selbst nennen. |
| Benachbarte Netze zusammengefasst | Die Liste von Apple schrumpft von 285.228 auf 6.879 Einträge. |
| Private Relay als eigenes Feld | Von 5.705 geprüften Netzen standen 83 % auch auf der Rechenzentrumsliste und 15 % auf der VPN-Liste. Ohne das Feld sähe ein iPhone wie ein VPN-Server aus. |
| IP2Proxy LITE nur mit eigenem Token | Der Anbieter verlangt ein Konto. Ohne Token fehlt das Feld `public_proxy`, der Rest läuft unverändert. |
| Zeitzone nach Land statt nach Ort | PHP kennt die Zeitzonen jedes Landes. In einer Stichprobe vom 1.1.2027 enthielten sie in allen 58.420 Fällen auch die Zeitzone aus IP2Location LITE DB11. Eine zweite Standortdatenbank ist dafür nicht nötig. In großen Ländern wie den USA fällt ein VPN im selben Land nicht auf. |
| Weltkarte als eigene Datei | Ein Kartendienst würde die Adresse jedes Besuchers erfahren. Die Umrisse sind grob, weil der Ort nur ungefähr stimmt. |
| Alte Listen geben `null` statt `false` | Fällt der Cronjob aus, soll niemand ein „nein“ aus alten Daten bekommen. Tor gilt einen Tag, öffentliche Proxys gelten drei und die anderen 14 Tage. |
| Aufbau der Antwort wie in der alten Fassung, neue Felder kommen dazu | Vorhandene Aufrufer funktionieren weiter. |
| Browser und Gerät mit wenigen Mustern statt einer Bibliothek | Die Muster kennen die verbreiteten Browser. Eine Bibliothek bringt große Listen mit, die jemand aktualisieren muss. |
| HTML-Seite ohne PHP und Build-Schritt | Sie holt alles aus `/api`. Ihre Content Security Policy erlaubt nur eigene Dateien. |
| Kein Standort über ipwhois.app | Der alte Code war nicht aktiv. Er hätte die Adresse und die Browserkennung jedes Besuchers unverschlüsselt an einen fremden Dienst geschickt. |
| Reverse-DNS nur für die Adresse der Verbindung | siehe Sicherheit |

## Sicherheit

- Nur `public/` ist erreichbar. Die `.htaccess` im Hauptordner sperrt alles, falls die Domain falsch zeigt.
- Adressen aus Kopfzeilen löst der Server nie auf. Sonst könnte jeder mit `X-Forwarded-For: 10.0.0.1` interne Rechnernamen des Hosters abfragen oder den Server mit vielen DNS-Anfragen aufhalten.
- Cookies und Zugangsdaten stehen nicht in der Antwort. Sonst könnte ein eingeschleustes Skript auf derselben Domain Cookies lesen, die mit `HttpOnly` geschützt sind.
- Der Hostname kommt vom Betreiber des Netzes, zu dem die Adresse gehört. Er kann beliebig lauten und ist kein Nachweis. Wer ihn oder eine Kopfzeile in HTML einsetzt, muss ihn dort maskieren. `public/page.js` nutzt dafür nur `textContent`.
- Die Gegenprüfung des Hostnamens nennt nicht, wohin der Name stattdessen führt. Sonst könnte jemand über seinen eigenen PTR-Eintrag interne Adressen des Hosters abfragen.
- Lädt eine Quelle nicht oder liefert sie zu wenige Einträge, bleibt die bisherige Datei liegen. Der Cronjob meldet den Fehler.
- Das Token für IP2Proxy liegt in `data/`, außerhalb von `public/`. Fehlermeldungen zeigen `token=[hidden]`, weil Cron sie per Mail verschickt.
- Fehlermeldungen stehen im PHP-Protokoll, nicht in der Antwort. Die PHP-Version ist nicht erkennbar.
- Jeder Aufrufer darf 60 Anfragen je Minute stellen, danach kommt 429 mit `Retry-After`. Die Zahl steht in `public/api.php`. Bei IPv6 zählt das /64-Netz als ein Aufrufer.
- Kann der Server den Zähler nicht schreiben, antwortet die Schnittstelle ohne Grenze und meldet das im PHP-Protokoll.
- PHP bietet für Reverse-DNS keine eigene Wartezeit. Antwortet der DNS-Server nicht, wartet die Anfrage so lange, wie das Betriebssystem es vorgibt.

## Datenschutz

IP-Adressen sind personenbezogene Daten. Die Anwendung setzt keine Cookies, speichert keine Adresse im Klartext und schickt nichts an einen Dienst für Standortdaten.

- `Cache-Control: no-store` verbietet Browsern und Proxys, die Antwort zu speichern.
- Bildschirm, Fenster, Zeitzone und Sprachen zeigt die HTML-Seite nur an. Auch die Zeitzone vergleicht sie im Browser. Sie überträgt sie nicht.
- Standort, Provider, Tor, VPN und Private Relay schlägt der Server in eigenen Dateien nach. Der Cronjob lädt sie, dabei sehen die Quellen nur die Adresse des Servers.
- Um beide Adressen zu zeigen, fragt die HTML-Seite zusätzlich `v4.<domain>` oder `v6.<domain>` ab. Damit steht auch die zweite Adresse im Zugriffsprotokoll.
- Beim Reverse-DNS geht die Adresse an den DNS-Server des Hosters und von dort an den Betreiber des Netzes, zu dem sie gehört.
- Für die Anfragegrenze legt die Anwendung je Minute und Aufrufer eine Datei unter `data/limits/` an. Der Name ist ein Hash der IP-Adresse mit einem Zufallsschlüssel, die Dateigröße ist die Zahl der Anfragen. Solange der Schlüssel existiert, ist der Hash ein pseudonymes personenbezogenes Datum. Beides löscht die erste Anfrage ab der übernächsten Minute. Ohne weitere Anfragen bleibt es liegen.
- Das Zugriffsprotokoll des Webservers führt der Hoster. Speicherdauer und Kürzung der IP-Adressen stellst du dort ein.

## Ideen für später

- Das Land der Adresse auf der Weltkarte einfärben. Dafür eignet sich `ne_50m_admin_0_countries` von Natural Earth, als SVG etwa 569 KB groß, komprimiert 70 KB. Die gröbere Fassung `ne_110m_admin_0_countries` hat nur 89 KB, kennt aber nur 175 statt 229 Länder und Gebiete. Dort fehlen zum Beispiel Singapur, Malta und Liechtenstein.
