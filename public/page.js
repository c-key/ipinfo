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

const countries = new Intl.DisplayNames('de', { type: 'region' });
const isV6 = (ip) => ip.includes(':');

function place(location) {
  const country = location?.country && countries.of(location.country);
  return [location?.city, location?.region, country].filter(Boolean).join(', ') || 'unbekannt';
}

/** The circle is large on purpose, because the place is only approximate. */
function showMap(location) {
  const { latitude, longitude } = location ?? {};
  const known = typeof latitude === 'number' && typeof longitude === 'number';
  byId('map').hidden = !known;
  if (known) {
    byId('place').setAttribute('transform', `translate(${longitude} ${-latitude})`);
    byId('world').setAttribute('aria-label', `Weltkarte, markiert ist ungefähr ${place(location)}`);
  }
}

/** Compares offsets instead of names, because many zones share the same time. */
function timeZone(location) {
  if (!location?.utc_offsets.length) {
    return null;
  }
  const minutes = -new Date().getTimezoneOffset();
  const pad = (number) => String(Math.trunc(Math.abs(number))).padStart(2, '0');
  const own = `${minutes < 0 ? '-' : '+'}${pad(minutes / 60)}:${pad(minutes % 60)}`;
  const offsets = location.utc_offsets.map((offset) => `UTC${offset}`);
  const theirs = offsets.length > 2 ? `${offsets[0]} bis ${offsets.at(-1)}` : offsets.join(' und ');
  return location.utc_offsets.includes(own)
    ? 'passt zum Land der Adresse'
    : `passt nicht: dein Gerät hat UTC${own}, ${countries.of(location.country)} hat ${theirs}. `
      + 'Das deutet auf VPN, Proxy oder eine Reise hin.';
}

function listed({ detected, list_time: time }, yes, no) {
  if (detected === null) {
    return time ? 'nicht geprüft' : 'unbekannt, die Liste fehlt';
  }
  return `${detected ? yes : no} (Liste vom ${new Date(time).toLocaleString('de-DE')})`;
}

function showAnonymizer(location, { tor, vpn, datacenter, private_relay: relay, public_proxy: openProxy, proxy }) {
  show('anonymizer', [
    ['Tor', listed(tor, 'ja', 'nein')],
    ['iCloud Private Relay', listed(relay, 'ja', 'nein')],
    // The other lists contain most relay addresses too, because Apple rents them from large networks.
    ['VPN', listed(vpn, relay.detected ? 'ja, wegen Private Relay' : 'ja, vermutlich', 'nein, steht auf keiner Liste')],
    ['Rechenzentrum', listed(datacenter, relay.detected ? 'ja, wegen Private Relay' : 'ja, vielleicht ein eigener VPN-Server', 'nein')],
    ['Öffentlicher Proxy', openProxy && listed(openProxy, 'ja', 'nein, steht nicht auf der Liste')],
    ['Proxy', proxy.detected ? `ja, er meldet sich mit ${proxy.headers.join(', ')}` : 'keiner hat sich gemeldet'],
    ['Weitergeleitet für', proxy.addresses.join(', ')],
    ['Zeitzone', timeZone(location)],
  ]);
  byId('ip2proxy').hidden = !openProxy;
}

/** A browser uses only one IP version per connection. The subdomain for the other one exists only with that version. */
async function otherAddress(ip) {
  const host = location.host.replace(/^v[46]\./, '');
  try {
    const url = `${location.protocol}//${isV6(ip) ? 'v4' : 'v6'}.${host}/api/ip.json`;
    const other = (await (await fetch(url, { signal: AbortSignal.timeout(5000) })).json()).ip;
    return other && isV6(other) !== isV6(ip) ? other : null;
  } catch {
    return null;
  }
}

function showServer({ client, connection, request }, other) {
  byId('ip').textContent = client.ip;
  byId('copy').hidden = !navigator.clipboard;
  const hostname = client.ips[client.ip]?.hostname;
  byId('check').hidden = !hostname;
  show('server', [
    [isV6(client.ip) ? 'IPv6' : 'IPv4', client.ip],
    [isV6(client.ip) ? 'IPv4' : 'IPv6', other],
    ['Hostname', hostname ?? 'keiner'],
    ['Standort', place(client.location)],
    ['Provider', client.provider ? `${client.provider.name ?? 'unbekannt'} (AS${client.provider.asn})` : 'unbekannt'],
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
  showServer(data, 'wird geprüft …');
  showMap(data.client.location);
  showAnonymizer(data.client.location, data.client.anonymizer);
  showHeaders(data.http);
  showServer(data, await otherAddress(data.client.ip) ?? 'nicht vorhanden oder nicht erreichbar');
}

byId('copy').addEventListener('click', async () => {
  try {
    await navigator.clipboard.writeText(byId('ip').textContent);
    byId('status').textContent = 'Adresse kopiert.';
  } catch {
    byId('status').textContent = 'Kopieren hat nicht geklappt.';
  }
});
byId('verify').addEventListener('click', async () => {
  byId('verified').textContent = 'wird geprüft …';
  try {
    const response = await fetch('/api?verify=hostname');
    const { client } = await response.json();
    const name = client.ips[client.ip].hostname;
    byId('verified').textContent = client.hostname_check.verified
      ? `Bestätigt: Der DNS-Eintrag von ${name} führt zurück zu ${client.ip}.`
      : `Nicht bestätigt: Der DNS-Eintrag von ${name} führt nicht zu ${client.ip}. Der Name kann frei erfunden sein.`;
  } catch {
    byId('verified').textContent = 'Die Prüfung hat nicht geklappt.';
  }
});
addEventListener('resize', showLocal);
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', showLocal);
showLocal();
load().catch((error) => {
  byId('ip').textContent = 'nicht verfügbar';
  byId('status').textContent = error instanceof TypeError ? 'Der Server ist nicht erreichbar.' : error.message;
});
