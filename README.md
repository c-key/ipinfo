# IP-Info

Zeigt einem Client, mit welcher IP-Adresse, welchem Browser und welchen HTTP-Kopfzeilen er beim Server ankommt. Läuft auf normalem PHP-Webspace, ohne Datenbank und ohne fremde Pakete.

| Aufruf | Antwort |
| --- | --- |
| `/` | HTML-Seite mit allen Angaben. Bildschirm, Fenster, Zeitzone und Sprachen liest sie im Browser aus und überträgt sie nicht. |
| `/api` | alle Angaben als JSON |
| `/api/ip`, `/api/ip.txt` | nur die IP-Adresse als Text |
| `/api/ip.json` | `{"ip":"203.0.113.7"}` |
| `/api/ip.yaml` | `ip: "203.0.113.7"` |

## Beispiel für `/api`

```json
{
  "client": {
    "ip": "203.0.113.7",
    "port": "51234",
    "ips": {
      "203.0.113.7": { "ip": "203.0.113.7", "hostname": "host.example.net", "count": 1, "valid": true }
    },
    "browser": { "name": "Firefox", "version": "146.0" },
    "os": "Windows",
    "device": "computer"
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
| `client.port` | Port der Verbindung auf der Seite des Clients |
| `client.ips` | diese Adresse und alle aus Kopfzeilen wie `X-Forwarded-For`. Kopfzeilen kann der Client frei erfinden. |
| `…hostname` | Name aus dem Reverse-DNS, nur für `client.ip` und nur bei einer öffentlichen Adresse, sonst `null` |
| `…count` | wie oft die Adresse vorkam |
| `…valid` | `true` bei einer öffentlichen Adresse |
| `client.browser`, `client.os` | Name und Version aus den Client Hints `Sec-CH-UA`, sonst aus `User-Agent`. Unbekanntes ist `null`. |
| `client.device` | `phone`, `tablet`, `computer`, `bot` oder `other`. Ein iPad gibt sich meist als Mac aus und erscheint dann als `computer`. |
| `connection` | HTTP-Version, TLS-Version und Verschlüsselungsverfahren. Ohne TLS oder hinter einem Proxy sind die TLS-Werte `null`. |
| `request.id` | Kennung aus dem Apache-Protokoll. Ohne `mod_unique_id` ist sie zufällig. |
| `request.time` | Zeitpunkt in UTC |
| `http` | alle Kopfzeilen außer `Host`, nach dem ersten Wort gruppiert. `Accept…` ist nach Gewichtung sortiert. `Cookie`, `Authorization` und `Proxy-Authorization` erscheinen als `[hidden]`. |

- Fehler kommen als `{"error":"…"}` mit Status 404 (unbekanntes Format), 405 (nicht `GET` oder `HEAD`), 429 (mehr als 60 Anfragen je Minute) oder 500. Bei 429 nennt `Retry-After` die Wartezeit in Sekunden.
- Skripte auf fremden Webseiten können die Antwort nicht lesen, weil CORS nicht freigegeben ist.

## Lokal starten

Voraussetzung ist Docker. Die Seite läuft danach auf http://127.0.0.1:8114/.

```sh
docker compose -f docker/compose.yml up -d --build
```

## Dokumentation

- [Installation und Betrieb](docs/hosting.md)
- [Architektur, Sicherheit und Datenschutz](docs/architecture.md)
- [Entwicklung und Prüfungen](docs/development.md)

## Lizenz

MIT, siehe [LICENSE](LICENSE).
