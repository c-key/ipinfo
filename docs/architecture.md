# Architektur, Sicherheit und Datenschutz

```mermaid
flowchart LR
    client[Client] --> page[public/index.html] --> api
    client --> api[public/api.php] --> limit[(data/limits)]
    api --> dns[Reverse-DNS]
```

## Schichten

| Ordner | Inhalt | Darf nutzen |
| --- | --- | --- |
| `src/Domain` | `IpAddress` liest und prüft Adressen, `UserAgent` erkennt Browser, Betriebssystem und Gerät | nichts |
| `src/Application` | `DescribeClient` und die Ports `HostnameLookup`, `RequestLimit` | Domain |
| `src/Infrastructure` | Reverse-DNS, Anfragegrenze mit Dateien | Application, Domain |
| `src/Presentation` | Zugriff auf `$_SERVER`, Gruppierung der Kopfzeilen, HTTP-Antwort | Application, Domain |

`public/api.php` verbindet die Schichten. Deptrac prüft die Regeln. Eine neue Quelle, z. B. für den Standort, bekommt einen Port in `Application` und eine Klasse in `Infrastructure`.

## Entscheidungen

| Entscheidung | Grund |
| --- | --- |
| Keine Laufzeitpakete, eigener Autoloader | Es gibt zwei Routen ohne Parameter. Ohne Pakete muss auf dem Webspace nichts aktualisiert werden. |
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
- Fehlermeldungen stehen im PHP-Protokoll, nicht in der Antwort. Die PHP-Version ist nicht erkennbar.
- Jeder Aufrufer darf 60 Anfragen je Minute stellen, danach kommt 429 mit `Retry-After`. Die Zahl steht in `public/api.php`. Bei IPv6 zählt das /64-Netz als ein Aufrufer.
- Kann der Server den Zähler nicht schreiben, antwortet die Schnittstelle ohne Grenze und meldet das im PHP-Protokoll.
- PHP bietet für Reverse-DNS keine eigene Wartezeit. Antwortet der DNS-Server nicht, wartet die Anfrage so lange, wie das Betriebssystem es vorgibt.

## Datenschutz

IP-Adressen sind personenbezogene Daten. Die Anwendung setzt keine Cookies, speichert keine Adresse im Klartext und schickt nichts an einen Dienst für Standortdaten.

- `Cache-Control: no-store` verbietet Browsern und Proxys, die Antwort zu speichern.
- Bildschirm, Fenster, Zeitzone und Sprachen zeigt die HTML-Seite nur an. Sie überträgt sie nicht.
- Beim Reverse-DNS geht die Adresse an den DNS-Server des Hosters und von dort an den Betreiber des Netzes, zu dem sie gehört.
- Für die Anfragegrenze legt die Anwendung je Minute und Aufrufer eine Datei unter `data/limits/` an. Der Name ist ein Hash der IP-Adresse mit einem Zufallsschlüssel, die Dateigröße ist die Zahl der Anfragen. Solange der Schlüssel existiert, ist der Hash ein pseudonymes personenbezogenes Datum. Beides löscht die erste Anfrage ab der übernächsten Minute. Ohne weitere Anfragen bleibt es liegen.
- Das Zugriffsprotokoll des Webservers führt der Hoster. Speicherdauer und Kürzung der IP-Adressen stellst du dort ein.
