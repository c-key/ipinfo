import {
  anonymizerRows, changes, headerRows, isV6, place, refresher, report, serverRows, timeZoneRows,
} from './describe.js';
import { texts } from './texts.js';

const t = texts[document.documentElement.lang];
const byId = (id) => document.getElementById(id);
const shownRows = {};
let shownData = null;

/** Header values and hostnames are chosen by others, therefore only textContent and never HTML. */
function show(id, rows) {
  shownRows[id] = rows.filter(([, value]) => value);
  byId(id).replaceChildren(...shownRows[id].flatMap(([name, value]) => {
    const term = document.createElement('dt');
    const description = document.createElement('dd');
    term.textContent = name;
    description.textContent = value;
    return [term, description];
  }));
}

/** The circle is large on purpose, because the place is only approximate. */
function showMap(location) {
  const { latitude, longitude } = location ?? {};
  const known = typeof latitude === 'number' && typeof longitude === 'number';
  byId('map').hidden = !known;
  if (known) {
    byId('place').setAttribute('transform', `translate(${longitude} ${-latitude})`);
    byId('world').setAttribute('aria-label', t.map(place(t, location)));
  }
}

function showLocal() {
  const matches = (query) => matchMedia(query).matches;
  show('local', [
    [t.screen, `${screen.width} × ${screen.height}, ${t.scale(Math.round(devicePixelRatio * 100))}`],
    [t.window, `${innerWidth} × ${innerHeight}`],
    [t.timeZone, Intl.DateTimeFormat().resolvedOptions().timeZone],
    [t.languages, navigator.languages.join(', ')],
    [t.scheme, matches('(prefers-color-scheme: dark)') ? t.dark : t.light],
    [t.reducedMotion, matches('(prefers-reduced-motion: reduce)') ? t.yes : t.no],
    [t.touch, navigator.maxTouchPoints > 0 ? t.yes : t.no],
    [t.cookies, navigator.cookieEnabled ? t.yes : t.no],
  ]);
}

/** A browser uses only one IP version per connection. The subdomain for the other one exists only with that version. */
async function otherAddress(ip) {
  const host = location.host.replace(/^v[46]\./, '');
  try {
    const url = `${location.protocol}//${isV6(ip) ? 'v4' : 'v6'}.${host}/api/ip.json`;
    const other = await (await fetch(url, { signal: AbortSignal.timeout(5000) })).json();
    return other.ip && isV6(other.ip) !== isV6(ip) ? other : null;
  } catch {
    return null;
  }
}

async function load() {
  const response = await fetch('/api');
  if (response.status === 429) {
    throw new Error(t.tooMany(response.headers.get('Retry-After')));
  }
  if (!response.ok) {
    throw new Error(t.serverError);
  }
  const data = await response.json();
  const { client } = data;
  const now = new Date();
  byId('status').textContent = shownData ? changes(t, shownData, data, now) : '';
  shownData = data;
  byId('verified').textContent = '';
  byId('ip').textContent = client.ip;
  byId('copy').hidden = !navigator.clipboard;
  byId('report').hidden = !navigator.clipboard;
  byId('check').hidden = !client.ips[client.ip]?.hostname;
  byId('ip2proxy').hidden = !client.anonymizer.public_proxy;
  show('server', serverRows(t, data));
  showMap(client.location);
  show('anonymizer', [
    ...anonymizerRows(t, client.anonymizer),
    ...timeZoneRows(t, client.location, now.getTime(), -now.getTimezoneOffset()),
  ]);
  show('headers', headerRows(data.http));
  show('server', serverRows(t, data, await otherAddress(client.ip)));
}

async function copy(text, message) {
  try {
    await navigator.clipboard.writeText(text);
    byId('status').textContent = message;
  } catch {
    byId('status').textContent = t.copyFailed;
  }
}

byId('copy').addEventListener('click', () => copy(byId('ip').textContent, t.copied));
byId('report').addEventListener('click', () => {
  const sections = ['server', 'anonymizer', 'local', 'headers']
    .map((id) => [byId(id).closest('section').querySelector('h2').textContent, shownRows[id]]);
  return copy(report(t, `IP-Info, ${location.origin}`, sections), t.reportCopied);
});
byId('verify').addEventListener('click', async () => {
  byId('verified').textContent = t.checking;
  try {
    const response = await fetch('/api?verify=hostname');
    const { client } = await response.json();
    const name = client.ips[client.ip].hostname;
    byId('verified').textContent = (client.hostname_check.verified ? t.verified : t.notVerified)(name, client.ip);
  } catch {
    byId('verified').textContent = t.verifyFailed;
  }
});
addEventListener('resize', showLocal);
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', showLocal);

const refresh = refresher({
  load,
  failed(error, shownAt) {
    const reason = error instanceof TypeError ? t.unreachable : error.message;
    if (shownAt === null) {
      byId('ip').textContent = t.unavailable;
    }
    byId('status').textContent = shownAt === null
      ? reason
      : `${reason} ${t.dataFrom(new Date(shownAt).toLocaleString(t.locale))}`;
  },
  hidden: () => document.hidden,
  maxAge: 30 * 60 * 1000,
});
document.addEventListener('visibilitychange', refresh);
for (const event of ['focus', 'pageshow', 'online']) {
  addEventListener(event, refresh);
}
showLocal();
refresh();
