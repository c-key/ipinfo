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

/** "+05:30" becomes 330. */
function toMinutes(offset) {
  const [hours, minutes] = offset.slice(1).split(':').map(Number);
  return (offset.startsWith('-') ? -1 : 1) * (hours * 60 + minutes);
}

/** Both values are minutes relative to this device, the smaller one first. */
function difference(from, to) {
  const hours = (minutes) => (Math.abs(minutes) / 60).toLocaleString('de-DE');
  const unit = (minutes) => (Math.abs(minutes) === 60 ? 'Stunde' : 'Stunden');
  if (from < 0 && to > 0) {
    return `zwischen ${hours(from)} ${unit(from)} früher und ${hours(to)} ${unit(to)} später`;
  }
  const [near, far] = from < 0 ? [to, from] : [from, to];
  const range = near === far ? hours(near) : `${hours(near)} bis ${hours(far)}`;
  return `${range} ${unit(far)} ${from < 0 ? 'früher' : 'später'}`;
}

/** Compares offsets instead of names, because many zones share the same time. */
function timeZone(location) {
  if (!location?.utc_offsets.length) {
    return [];
  }
  const now = new Date();
  const own = -now.getTimezoneOffset();
  const offsets = location.utc_offsets.map(toMinutes);
  if (offsets.includes(own)) {
    return [['Zeitzone', 'passt zum Land der Adresse']];
  }
  const join = (values) => (values.length > 2 ? `${values[0]} bis ${values.at(-1)}` : values.join(' und '));
  const clock = (offset) => new Date(now.getTime() + offset * 60000)
    .toLocaleString('de-DE', { timeZone: 'UTC', weekday: 'short', hour: '2-digit', minute: '2-digit' });
  const pad = (number) => String(Math.trunc(Math.abs(number))).padStart(2, '0');
  return [
    ['Zeitzone', `passt nicht: dein Gerät hat UTC${own < 0 ? '-' : '+'}${pad(own / 60)}:${pad(own % 60)}, `
      + `im Land der Adresse gilt ${join(location.utc_offsets.map((offset) => `UTC${offset}`))}. `
      + 'Das deutet auf VPN, Proxy oder eine Reise hin.'],
    ['Zeitunterschied', `dort ist es ${difference(offsets[0] - own, offsets.at(-1) - own)}`],
    ['Ortszeit dort', join(offsets.map(clock))],
  ];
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
    ...timeZone(location),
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

const maxAge = 30 * 60 * 1000;
let shown = null;
let loading = false;

/** Names what a reload changed. The times of the lists are left out, because they change several times a day. */
function announce({ client }) {
  const facts = {
    'IP-Adresse': client.ip,
    Standort: place(client.location),
    Provider: client.provider?.name ?? 'unbekannt',
    'Tor, VPN und Proxy': Object.values(client.anonymizer).map((check) => check?.detected).join(),
  };
  if (shown) {
    const changed = Object.keys(facts).filter((name) => facts[name] !== shown.facts[name])
      .map((name) => (name === 'IP-Adresse' ? `${name} (vorher ${shown.facts[name]})` : name));
    byId('status').textContent = `Um ${new Date().toLocaleTimeString('de-DE', { timeStyle: 'short' })} Uhr automatisch aktualisiert. `
      + (changed.length ? `Geändert: ${changed.join(', ')}.` : 'Adresse, Standort und Provider sind gleich geblieben.');
  } else {
    byId('status').textContent = '';
  }
  byId('verified').textContent = '';
  shown = { facts, at: Date.now() };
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
  announce(data);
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

/** Runs at the start and whenever the visitor returns. Recent data stays as it is. */
async function refresh() {
  if (loading || (shown && (document.hidden || Date.now() - shown.at < maxAge))) {
    return;
  }
  loading = true;
  try {
    await load();
  } catch (error) {
    const reason = error instanceof TypeError ? 'Der Server ist nicht erreichbar.' : error.message;
    if (shown) {
      byId('status').textContent = `${reason} Die Angaben sind vom ${new Date(shown.at).toLocaleString('de-DE')}.`;
    } else {
      byId('ip').textContent = 'nicht verfügbar';
      byId('status').textContent = reason;
    }
  } finally {
    loading = false;
  }
}

document.addEventListener('visibilitychange', refresh);
for (const event of ['focus', 'pageshow', 'online']) {
  addEventListener(event, refresh);
}
showLocal();
refresh();
