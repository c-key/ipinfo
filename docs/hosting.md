# Installation und Betrieb

Der Hoster braucht PHP ab 8.5 mit `zlib` und `openssl`, Cronjobs, etwa 250 MB Speicherplatz und Apache mit `mod_rewrite` und `mod_headers`. Mit `mod_unique_id` stimmt `request.id` mit dem Apache-Protokoll überein.

## Neu einrichten

1. Die Dateien für den Webspace zusammenstellen. Sie liegen danach in `build/release`:

   ```powershell
   docker build -f docker/Dockerfile --target release --output build/release .
   ```

   Den Inhalt in einen Ordner auf dem Webspace laden. Composer ist dort nicht nötig.
2. Die Domain auf den Ordner `public/` legen.
3. Daneben den Ordner `data/` anlegen. PHP muss darin schreiben dürfen, dort liegen Listen, Standortdaten und der Zähler für die Anfragegrenze.
4. Einen Cronjob jede Stunde anlegen, z. B. 17 Minuten nach der vollen Stunde:

   ```
   17 * * * * php /pfad/zum/ordner/bin/update-data.php
   ```

   Einmal von Hand starten. Danach sind Standort, Provider und Listen gefüllt.

Der Cronjob lädt nur, was fällig ist, und gibt nur bei Fehlern etwas aus:

| Daten | Abstand | Grund |
| --- | --- | --- |
| Tor | jede Stunde, etwa 0,3 MB | Ausgänge wechseln laufend. Das Tor-Projekt baut die Liste nach eigener Angabe höchstens alle 40 Minuten neu. |
| VPN, Rechenzentrum | jeden Tag, etwa 1,3 MB | Die Quellen bauen ihre Listen täglich oder öfter. |
| Sperrliste | jeden Tag, etwa 0,3 MB | IPsum erscheint täglich. |
| iCloud Private Relay | jeden Tag, etwa 12 MB | Apple nennt keinen Abstand. |
| Standort, Provider | jeden Monat, etwa 65 MB | DB-IP veröffentlicht am Monatsersten. Fehlt die neue Datei noch, versucht der Cronjob es jede Stunde wieder. |

Die Minute 17 meidet die volle Stunde, zu der viele Server gleichzeitig abfragen.

`https://<domain>/api/status` antwortet mit 503, sobald eine Datei fehlt oder zu alt ist. Ein Überwachungsdienst, der den Status abfragt, meldet so einen ausgefallenen Cronjob. Eine Abfrage je Stunde reicht.

## Öffentliche Proxys erkennen

Freiwillig. Die Liste IP2Proxy LITE kennt öffentliche Proxys und Web-Proxys, die sich nicht über Kopfzeilen melden. PHP braucht dafür die Erweiterung `zip` und `data/` etwa 200 MB mehr Platz.

1. Auf [IP2Location.com](https://www.ip2location.com/) ein kostenloses Konto anlegen und dort das Download-Token kopieren.
2. Das Token als einzige Zeile in die Datei `data/ip2proxy-token` schreiben. Es gehört nicht ins Repository.
3. `php bin/update-data.php` einmal von Hand starten. Danach lädt der Cronjob die Liste jeden Tag.

Meldet der Cronjob `NO PERMISSION`, ist das Token falsch. Ist die Liste älter als drei Tage, steht `null` in `detected`. Zum Abschalten die Datei `data/ip2proxy-token` löschen.

## IPv4 und IPv6 gleichzeitig anzeigen

Ein Browser nutzt je Verbindung nur eine der beiden Adressen. Für die zweite braucht die Seite zwei Subdomains vor ihrem eigenen Namen. Beispiel für `ip.example.org`:

| Name | A-Eintrag | AAAA-Eintrag |
| --- | --- | --- |
| `ip.example.org` | ja | ja |
| `v4.ip.example.org` | ja | nein |
| `v6.ip.example.org` | nein | ja |

Alle drei zeigen beim Hoster auf denselben Ordner `public/` und brauchen ein gültiges Zertifikat. Ein CNAME geht nicht, weil er beide Einträge übernimmt. Ohne die Subdomains steht bei der zweiten Adresse „nicht vorhanden oder nicht erreichbar“.

## Von der alten Fassung umsteigen

`lib/` und die alten Dateien in `public/` löschen, dann neu einrichten wie oben. Der Aufbau der Antwort bleibt gleich. Anders ist:

| Fall | Vorher | Jetzt |
| --- | --- | --- |
| Adresse der Verbindung | nicht erkennbar | `client.ip`, in `ips` an erster Stelle |
| Reihenfolge in `ips` | absteigend nach Adresse | erst die Verbindung, dann die Kopfzeilen |
| Hostname für Adressen aus Kopfzeilen und für private Adressen | wird abgefragt | `null` |
| Adresse ohne Hostnamen | `hostname` wiederholt die Adresse | `null` |
| Kopfzeile `Forwarded`, Adresse mit Port | PHP-Warnung, kaputtes JSON | Adresse wird gelesen |
| Angabe, die keine Adresse ist, z. B. `unknown` | PHP-Warnung, kaputtes JSON | fehlt in `ips`, steht weiter unter `http` |
| Netz `100.64.0.0/10` (Mobilfunk, DS-Lite) | `valid: true` | `valid: false` |
| `Cookie`, `Authorization`, `Proxy-Authorization` | im Klartext | `[hidden]` |
| `Accept…` | in der gesendeten Reihenfolge | nach Gewichtung sortiert |
| Zeitzone in `request.time` | wie im PHP eingestellt | UTC |
| `POST` und andere Methoden | Antwort | 405 |
| mehr als 60 Anfragen je Minute | Antwort | 429 |
| Aufruf über `http://` | Antwort | Umleitung auf `https://` |

## Prüfen

- `https://<domain>/api` nennt in `client.ip` deine öffentliche Adresse. Steht dort bei jedem Anschluss dieselbe, sieht PHP hinter einem Proxy nur dessen Adresse. Dann muss der Hoster die echte in `REMOTE_ADDR` eintragen, z. B. mit `mod_remoteip`. Sonst teilen sich alle Aufrufer eine Anfragegrenze.
- `connection.tls` in `/api` nennt die TLS-Version. Bei `null` endet TLS vor Apache an einem Proxy, dann beschreibt auch `connection.http` nur die Strecke zwischen Proxy und Apache.
- `client.anonymizer.proxy.detected` ist ohne Proxy `false`. Steht dort immer `true`, fügt ein Proxy des Hosters die Kopfzeilen an. Dann sagt das Feld nichts aus.
- `https://v4.<domain>/api/ip` nennt eine IPv4-Adresse, `https://v6.<domain>/api/ip` eine IPv6-Adresse.
- `https://<domain>/api/status` liefert 200.
- `https://<domain>/.user.ini` liefert 404.
- [SSL Labs](https://www.ssllabs.com/ssltest/) prüft TLS. Dort „Do not show the results on the boards“ ankreuzen. TLS 1.2 und 1.3 stellt der Hoster ein, HSTS setzt `public/.htaccess`.

## Sichern

Nur `data/ip2proxy-token`, falls vorhanden. Alles andere unter `data/` legt die Anwendung neu an.
