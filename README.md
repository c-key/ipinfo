# IP-Info

Zeigt einem Client, mit welcher IP-Adresse, welchem Browser und welchen HTTP-Kopfzeilen er beim Server ankommt. Dazu nennt es Standort, Provider und Hinweise auf Tor, VPN oder Proxy. Läuft auf normalem PHP-Webspace mit Cronjob, ohne Datenbankserver. Die Adresse eines Besuchers geht nicht an einen Dienst für Standortdaten.

| Aufruf | Antwort |
| --- | --- |
| `/` | HTML-Seite mit allen Angaben, deutsch oder englisch je nach Spracheinstellung des Browsers. Bildschirm, Fenster, Zeitzone und Sprachen liest sie im Browser aus und überträgt sie nicht. Wer nach 30 Minuten oder später zur offenen Seite zurückkehrt, bekommt neue Daten und einen Hinweis, was sich geändert hat. „Bericht kopieren“ legt alle Angaben als Text in die Zwischenablage, z. B. für eine Supportanfrage. |
| `/index.html`, `/en.html` | die Seite fest auf Deutsch oder Englisch |
| `/api` | alle Angaben als JSON |
| `/api?verify=hostname` | dazu `client.hostname_check`, die Gegenprüfung des Hostnamens |
| `/api/ip`, `/api/ip.txt` | nur die IP-Adresse als Text |
| `/api/ip.json` | `{"ip":"203.0.113.7","mac_address":null}` |
| `/api/ip.yaml` | dieselben zwei Felder als YAML |
| `/api/status` | ob Standortdaten und Listen aktuell sind. Status 200, wenn alle aktuell sind, sonst 503. |

## Beispiel für `/api?verify=hostname`

```json
{
  "client": {
    "ip": "203.0.113.7",
    "mac_address": null,
    "port": "51234",
    "ips": {
      "203.0.113.7": { "ip": "203.0.113.7", "hostname": "host.example.net", "count": 1, "valid": true }
    },
    "browser": { "name": "Firefox", "version": "146.0" },
    "os": "Windows",
    "device": "computer",
    "location": { "country": "DE", "region": "Bavaria", "city": "Munich", "latitude": 48.1374, "longitude": 11.5755, "utc_offsets": ["+01:00"] },
    "provider": { "asn": 64500, "name": "Example Net" },
    "blocklist": { "detected": false, "list_time": "2026-12-31T04:17:09+00:00" },
    "anonymizer": {
      "tor": { "detected": false, "list_time": "2026-12-31T16:17:04+00:00" },
      "vpn": { "detected": false, "list_time": "2026-12-31T04:17:05+00:00" },
      "datacenter": { "detected": false, "list_time": "2026-12-31T04:17:06+00:00" },
      "private_relay": { "detected": false, "list_time": "2026-12-31T04:17:08+00:00" },
      "proxy": { "detected": false, "headers": [], "addresses": [] }
    },
    "hostname_check": {
      "verified": true,
      "method": "Forward-confirmed reverse DNS: the PTR record of 203.0.113.7 names host.example.net, and an A record of host.example.net contains 203.0.113.7."
    }
  },
  "connection": { "http": "HTTP/2.0", "tls": "TLSv1.3", "cipher": "TLS_AES_256_GCM_SHA384" },
  "request": { "id": "azaGsw7S80Yu7tBpzRSfTQAAAAA", "time": "2026-12-31T16:45:39+00:00" },
  "http": {
    "USER": { "AGENT": "Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:146.0) Gecko/20100101 Firefox/146.0" },
    "ACCEPT": { "TYPE": ["*/*"], "LANGUAGE": ["de", "en;q=0.8"] }
  }
}
```

Die Werte im Beispiel sind erfunden.

## Antwort

| Feld | Bedeutung |
| --- | --- |
| `client.ip` | Adresse der Verbindung. Nur sie ist verlässlich. |
| `client.mac_address` | MAC-Adresse, wenn sie in der IPv6-Adresse steckt, sonst `null`. Mit ihr ist das Gerät in jedem Netz wiederzuerkennen. Bei einer zufälligen IPv6-Adresse liegt die Erkennung in etwa 1 von 262.000 Fällen falsch. |
| `client.port` | Port der Verbindung auf der Seite des Clients |
| `client.ips` | diese Adresse und alle aus Kopfzeilen wie `X-Forwarded-For`. Kopfzeilen kann der Client frei erfinden. |
| `…hostname` | Name aus dem Reverse-DNS, nur für `client.ip` und nur bei einer öffentlichen Adresse, sonst `null` |
| `…count` | wie oft die Adresse vorkam |
| `…valid` | `true` bei einer öffentlichen Adresse |
| `client.browser`, `client.os` | Name und Version aus den Client Hints `Sec-CH-UA`, sonst aus `User-Agent`. Unbekanntes ist `null`. |
| `client.device` | `phone`, `tablet`, `computer`, `bot` oder `other`. Ein iPad gibt sich meist als Mac aus und erscheint dann als `computer`. |
| `client.location` | Land als ISO-Kürzel, Region, Ort und Koordinaten nach DB-IP. Der Ort ist ungefähr und kann falsch sein. |
| `…utc_offsets` | alle Zeitabstände zu UTC, die in diesem Land gerade gelten. Hat das Gerät einen anderen, deutet das auf VPN, Proxy oder eine Reise hin. |
| `client.provider` | Nummer (ASN) und Name des Netzbetreibers |
| `client.blocklist` | ob die IPv4-Adresse auf mindestens drei Sperrlisten für Angriffe oder Spam steht. Bei wechselnden Adressen kann ein früherer Nutzer der Grund sein. Für IPv6 ist `detected` immer `null`. |
| `client.anonymizer.tor` | ob die Adresse ein Tor-Ausgang ist |
| `client.anonymizer.vpn` | ob die Adresse auf einer VPN-Liste steht. Die Listen haben Lücken, `false` ist kein Beweis. |
| `client.anonymizer.datacenter` | ob die Adresse einem Rechenzentrum oder VPN-Anbieter gehört. Ein selbst betriebener VPN-Server fällt nur hier auf. |
| `client.anonymizer.private_relay` | ob die Adresse zu iCloud Private Relay von Apple gehört. Bei `true` sind meist auch `datacenter` und manchmal `vpn` `true`. |
| `client.anonymizer.public_proxy` | ob die Adresse als öffentlicher Proxy bekannt ist. Das Feld gibt es nur, wenn [IP2Proxy LITE](docs/hosting.md#öffentliche-proxys-erkennen) eingerichtet ist. |
| `client.anonymizer.proxy` | Kopfzeilen, mit denen sich ein Proxy selbst nennt, und die Adressen darin. Ein Proxy, der sich nicht nennt, bleibt unerkannt. Der Client kann die Kopfzeilen auch erfinden. |
| `…detected`, `…list_time` | `null` bei `detected` heißt: Liste fehlt oder ist zu alt, oder sie gilt für diese Adresse nicht, z. B. bei privaten Adressen. `list_time` ist der Zeitpunkt des Downloads. |
| `client.hostname_check` | nur mit `?verify=hostname`. `method` beschreibt, wie geprüft wurde. Ohne Hostnamen ist `verified` `null`. |
| `connection` | HTTP-Version, TLS-Version und Verschlüsselungsverfahren. Ohne TLS oder hinter einem Proxy sind die TLS-Werte `null`. |
| `request.id` | Kennung aus dem Apache-Protokoll. Ohne `mod_unique_id` ist sie zufällig. |
| `request.time` | Zeitpunkt in UTC |
| `http` | alle Kopfzeilen außer `Host`, nach dem ersten Wort gruppiert. `Accept…` ist nach Gewichtung sortiert. `Cookie`, `Authorization` und `Proxy-Authorization` erscheinen als `[hidden]`. |

- Fehler kommen als `{"error":"…"}` mit Status 404 (unbekanntes Format), 405 (nicht `GET` oder `HEAD`), 429 (mehr als 60 Anfragen je Minute) oder 500. Bei 429 nennt `Retry-After` die Wartezeit in Sekunden.
- Skripte auf fremden Webseiten können die Antwort nicht lesen, weil CORS nicht freigegeben ist. Nur die eigene HTML-Seite darf `/api/ip` auf den Subdomains `v4.` und `v6.` lesen.

## Lokal starten

Voraussetzung ist Docker. Die Seite läuft danach auf http://127.0.0.1:8114/.

```sh
docker compose -f docker/compose.yml up -d --build
docker compose -f docker/compose.yml exec -u www-data web php bin/update-data.php
```

Der zweite Befehl lädt Standortdaten und Listen, zusammen etwa 80 MB. Ohne ihn bleiben diese Felder `null`.

## Datenquellen

| Daten | Quelle | Lizenz |
| --- | --- | --- |
| Standort, Provider | [IP Geolocation by DB-IP](https://db-ip.com) | CC BY 4.0 |
| Tor | [Ausgangsliste](https://check.torproject.org/torbulkexitlist) und [Onionoo](https://metrics.torproject.org/onionoo.html) des Tor-Projekts | keine Angabe gefunden |
| VPN, Rechenzentrum | [X4BNet/lists_vpn](https://github.com/X4BNet/lists_vpn) mit Daten von [IPLocate.io](https://www.iplocate.io) | MIT, Daten von IPLocate CC BY-SA 4.0 |
| VPN | [open-source-vpn-ip-lists](https://github.com/Joe12387/open-source-vpn-ip-lists) | CC0 |
| Sperrliste | [IPsum](https://github.com/stamparm/ipsum), Stufe 3 | Unlicense, gemeinfrei |
| iCloud Private Relay | [Adressliste von Apple](https://mask-api.icloud.com/egress-ip-ranges.csv) | keine Angabe gefunden |
| öffentliche Proxys, nur mit eigenem Konto | [IP2Proxy LITE](https://lite.ip2location.com/ip2proxy-lite) PX10 | CC BY-SA 4.0 |

Die Daten liegen nicht in diesem Repository. Nur die Umrisse der Weltkarte in `public/world.svg` sind enthalten, sie stammen von [Natural Earth](https://www.naturalearthdata.com) und sind gemeinfrei. DB-IP verlangt einen Link auf jeder Seite, die Standort oder Provider anzeigt. IP2Proxy verlangt einen festen Satz mit Link. Die HTML-Seite enthält beides.

## Dokumentation

- [Installation und Betrieb](docs/hosting.md)
- [Architektur, Sicherheit und Datenschutz](docs/architecture.md)
- [Entwicklung und Prüfungen](docs/development.md)

## Lizenz

MIT, siehe [LICENSE](LICENSE). Für die Datenquellen gelten ihre eigenen Lizenzen.
