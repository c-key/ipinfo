# Installation und Betrieb

Der Hoster braucht PHP ab 8.5 und Apache mit `mod_rewrite` und `mod_headers`. Mit `mod_unique_id` stimmt `request.id` mit dem Apache-Protokoll überein.

## Neu einrichten

1. `.htaccess`, `public/` und `src/` in einen Ordner auf dem Webspace laden. Composer ist dort nicht nötig.
2. Die Domain auf den Ordner `public/` legen.
3. Daneben den Ordner `data/` anlegen. PHP muss darin schreiben dürfen, dort liegt der Zähler für die Anfragegrenze.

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
- `https://<domain>/.user.ini` liefert 404.
- [SSL Labs](https://www.ssllabs.com/ssltest/) prüft TLS. Dort „Do not show the results on the boards“ ankreuzen. TLS 1.2 und 1.3 stellt der Hoster ein, HSTS setzt `public/.htaccess`.

## Sichern

Nicht nötig, es gibt keine dauerhaften Daten.
