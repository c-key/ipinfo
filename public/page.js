const byId = (id) => document.getElementById(id);
const devices = { phone: 'Smartphone', tablet: 'Tablet', computer: 'Laptop oder PC', bot: 'Bot', other: 'unbekannt' };

/** Header values and hostnames are chosen by others, therefore only textContent and never HTML. */
function show(id, rows) {
  byId(id).replaceChildren(...rows.filter(([, value]) => value).flatMap(([name, value]) => {
    const term = document.createElement('dt');
    const description = document.createElement('dd');
    term.textContent = name;
    description.textContent = value;
    return [term, description];
  }));
}

function showServer({ client, connection, request }) {
  byId('ip').textContent = client.ip;
  byId('copy').hidden = !navigator.clipboard;
  const others = Object.keys(client.ips).filter((ip) => ip !== client.ip);
  show('server', [
    ['Hostname', client.ips[client.ip]?.hostname ?? 'keiner'],
    ['Weitere Adressen aus Kopfzeilen', others.join(', ')],
    ['Port', client.port],
    ['Browser', client.browser && `${client.browser.name} ${client.browser.version}`],
    ['Betriebssystem', client.os],
    ['Gerät', devices[client.device]],
    ['Protokoll', connection.http],
    ['Verschlüsselung', connection.tls && `${connection.tls}, ${connection.cipher}`],
    ['Zeitpunkt', new Date(request.time).toLocaleString('de-DE')],
  ]);
}

function showHeaders(tree) {
  show('headers', Object.entries(tree).flatMap(([first, value]) => (
    typeof value === 'string'
      ? [[first, value]]
      : Object.entries(value).map(([rest, inner]) => [
        rest === '0' || (first === 'ACCEPT' && rest === 'TYPE') ? first : `${first}-${rest.replaceAll('_', '-')}`,
        [inner].flat().join(', '),
      ])
  )));
}

function showLocal() {
  const matches = (query) => matchMedia(query).matches;
  show('local', [
    ['Bildschirm', `${screen.width} × ${screen.height}, Skalierung ${Math.round(devicePixelRatio * 100)} %`],
    ['Fenster', `${innerWidth} × ${innerHeight}`],
    ['Zeitzone', Intl.DateTimeFormat().resolvedOptions().timeZone],
    ['Sprachen', navigator.languages.join(', ')],
    ['Farbschema', matches('(prefers-color-scheme: dark)') ? 'dunkel' : 'hell'],
    ['Weniger Bewegung', matches('(prefers-reduced-motion: reduce)') ? 'ja' : 'nein'],
    ['Touch', navigator.maxTouchPoints > 0 ? 'ja' : 'nein'],
    ['Cookies erlaubt', navigator.cookieEnabled ? 'ja' : 'nein'],
  ]);
}

async function load() {
  const response = await fetch('/api');
  if (response.status === 429) {
    throw new Error(`Zu viele Anfragen. Lade die Seite in ${response.headers.get('Retry-After')} Sekunden neu.`);
  }
  if (!response.ok) {
    throw new Error('Der Server meldet einen Fehler.');
  }
  const data = await response.json();
  showServer(data);
  showHeaders(data.http);
}

byId('copy').addEventListener('click', async () => {
  try {
    await navigator.clipboard.writeText(byId('ip').textContent);
    byId('status').textContent = 'Adresse kopiert.';
  } catch {
    byId('status').textContent = 'Kopieren hat nicht geklappt.';
  }
});
addEventListener('resize', showLocal);
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', showLocal);
showLocal();
load().catch((error) => {
  byId('ip').textContent = 'nicht verfügbar';
  byId('status').textContent = error instanceof TypeError ? 'Der Server ist nicht erreichbar.' : error.message;
});
