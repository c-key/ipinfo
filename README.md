# IP-Info

Zeigt einem Client als JSON, mit welcher IP-Adresse und welchen HTTP-Kopfzeilen er beim Server ankommt. Läuft auf normalem PHP-Webspace, ohne Datenbank und ohne fremde Pakete.

```
GET /api
```

```json
{
  "client": {
    "ip": "203.0.113.7",
    "port": "51234",
    "ips": {
      "203.0.113.7": { "ip": "203.0.113.7", "hostname": "host.example.net", "count": 1, "valid": true }
    }
  },
  "request": { "id": "azaGsw7S80Yu7tBpzRSfTQAAAAA", "time": "2026-12-31T16:45:39+00:00" },
  "http": {
    "USER": { "AGENT": "curl/8.23.0" },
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
| `request.id` | Kennung aus dem Apache-Protokoll. Ohne `mod_unique_id` ist sie zufällig. |
| `request.time` | Zeitpunkt in UTC |
| `http` | alle Kopfzeilen außer `Host`, nach dem ersten Wort gruppiert. `Cookie`, `Authorization` und `Proxy-Authorization` erscheinen als `[hidden]`. |

- Fehler kommen als `{"error":"…"}` mit Status 405 (nicht `GET` oder `HEAD`), 429 (mehr als 60 Anfragen je Minute) oder 500. Bei 429 nennt `Retry-After` die Wartezeit in Sekunden.
- Skripte auf fremden Webseiten können die Antwort nicht lesen, weil CORS nicht freigegeben ist.

## Lokal starten

Voraussetzung ist Docker. Die Schnittstelle läuft danach auf http://127.0.0.1:8114/api.

```sh
docker compose -f docker/compose.yml up -d --build
```

## Dokumentation

- [Installation und Betrieb](docs/hosting.md)
- [Architektur, Sicherheit und Datenschutz](docs/architecture.md)
- [Entwicklung und Prüfungen](docs/development.md)

## Lizenz

MIT, siehe [LICENSE](LICENSE).
