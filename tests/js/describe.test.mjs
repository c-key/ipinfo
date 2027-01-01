import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  anonymizerRows, changes, headerRows, place, refresher, report, serverRows, timeZoneRows,
} from '../../public/describe.js';
import { texts } from '../../public/texts.js';

const t = texts.de;
const now = Date.UTC(2027, 0, 1, 12);
const unlisted = { detected: false, list_time: '2027-01-01T10:00:00+00:00' };
const listed = { ...unlisted, detected: true };
const munich = { country: 'DE', region: 'Bavaria', city: 'Munich', utc_offsets: ['+01:00'] };

const answer = (client = {}) => ({
  client: {
    ip: '192.0.2.7',
    mac_address: null,
    port: '51234',
    ips: { '192.0.2.7': { hostname: 'host.example.net' } },
    browser: { name: 'Firefox', version: '146.0' },
    os: 'Windows',
    device: 'computer',
    location: munich,
    provider: { asn: 64500, name: 'Example Net' },
    blocklist: unlisted,
    anonymizer: {
      tor: unlisted,
      vpn: unlisted,
      datacenter: unlisted,
      private_relay: unlisted,
      proxy: { detected: false, headers: [], addresses: [] },
    },
    ...client,
  },
  connection: { http: 'HTTP/2.0', tls: null, cipher: null },
  request: { time: '2027-01-01T12:00:00+00:00' },
});

const timeZone = (offsets, own, language = t) => Object.fromEntries(timeZoneRows(language, { utc_offsets: offsets }, now, own));

test('time zone matches when one offset of the country is the own one', () => {
  for (const [offsets, own] of [[['+01:00'], 60], [['-01:00', '+00:00'], 0], [['-10:00', '-05:00'], -300], [['+05:45'], 345]]) {
    assert.deepEqual(timeZone(offsets, own), { Zeitzone: 'passt zum Land der Adresse' });
  }
});

test('time zone is left out without a country', () => {
  assert.deepEqual(timeZoneRows(t, null, now, 60), []);
  assert.deepEqual(timeZoneRows(t, { utc_offsets: [] }, now, 60), []);
});

test('time difference', () => {
  for (const [offsets, own, expected] of [
    [['+00:00'], 60, 'dort ist es 1 Stunde früher'],
    [['+02:00'], 60, 'dort ist es 1 Stunde später'],
    [['+05:30'], 60, 'dort ist es 4,5 Stunden später'],
    [['-03:30'], 0, 'dort ist es 3,5 Stunden früher'],
    [['-01:00', '+00:00'], 60, 'dort ist es 1 bis 2 Stunden früher'],
    [['-10:00', '-06:00', '-05:00'], 60, 'dort ist es 6 bis 11 Stunden früher'],
    [['+02:00', '+12:00'], 60, 'dort ist es 1 bis 11 Stunden später'],
    [['-10:00', '-05:00'], -420, 'dort ist es zwischen 3 Stunden früher und 2 Stunden später'],
  ]) {
    assert.equal(timeZone(offsets, own).Zeitunterschied, expected);
  }
});

test('time zone names both offsets and the local time', () => {
  const india = timeZone(['+05:30'], -210);
  assert.match(india.Zeitzone, /^passt nicht: dein Gerät hat UTC-03:30, im Land der Adresse gilt UTC\+05:30\./);
  assert.match(india['Ortszeit dort'], /^Fr.*17:30$/);
  assert.match(timeZone(['-01:00', '+00:00'], 60)['Ortszeit dort'], /11:00 und .*12:00$/);
  const usa = timeZone(['-10:00', '-06:00', '-05:00'], 60);
  assert.match(usa.Zeitzone, /UTC-10:00 bis UTC-05:00/);
  assert.match(usa['Ortszeit dort'], /02:00 bis .*07:00$/);
  assert.equal(timeZone(['+05:30'], 60, texts.en)['Time difference'], 'it is 4.5 hours later there');
});

test('server rows name address, place and provider', () => {
  const rows = Object.fromEntries(serverRows(t, answer()));
  assert.equal(rows.IPv4, '192.0.2.7');
  assert.equal(rows.IPv6, 'wird geprüft …');
  assert.equal(rows['MAC-Adresse'], false);
  assert.equal(rows.Hostname, 'host.example.net');
  assert.equal(rows.Standort, 'Munich, Bavaria, Deutschland');
  assert.equal(rows.Provider, 'Example Net (AS64500)');
  assert.match(rows.Sperrliste, /^nein \(Liste vom /);
  assert.equal(rows['Verschlüsselung'], null);
});

test('server rows cope with missing values', () => {
  const rows = Object.fromEntries(serverRows(t, answer({
    ips: {}, location: null, provider: null, browser: null, blocklist: { detected: null, list_time: null },
  }), null));
  assert.equal(rows.IPv6, 'nicht vorhanden oder nicht erreichbar');
  assert.equal(rows.Hostname, 'keiner');
  assert.equal(rows.Standort, 'unbekannt');
  assert.equal(rows.Provider, 'unbekannt');
  assert.equal(rows.Browser, null);
  assert.equal(rows.Sperrliste, 'unbekannt, die Liste fehlt');
});

test('the MAC address may be in either address', () => {
  const mac = '00:1b:44:11:3a:b7';
  const row = (client, other) => Object.fromEntries(serverRows(t, answer(client), other))['MAC-Adresse'];
  assert.match(row({ ip: '2001:db8::21b:44ff:fe11:3ab7', mac_address: mac }, null), /^00:1b:44:11:3a:b7 steckt/);
  assert.match(row({}, { ip: '2001:db8::21b:44ff:fe11:3ab7', mac_address: mac }), /^00:1b:44:11:3a:b7 steckt/);
  assert.equal(row({}, { ip: '2001:db8::1', mac_address: null }), 'steckt nicht in deiner IPv6-Adresse');
});

test('blocklist', () => {
  const row = (blocklist) => Object.fromEntries(serverRows(t, answer({ blocklist }), null)).Sperrliste;
  assert.match(row(listed), /^ja, auf mindestens drei Listen .*\(Liste vom .*\)\. Bei wechselnden/);
  assert.equal(row({ detected: null, list_time: unlisted.list_time }), 'nicht geprüft');
});

test('private relay explains the other lists', () => {
  const { anonymizer } = answer().client;
  const plain = Object.fromEntries(anonymizerRows(t, { ...anonymizer, vpn: listed }));
  assert.match(plain.VPN, /^ja, vermutlich/);
  assert.equal(plain['Öffentlicher Proxy'], undefined);
  assert.equal(plain.Proxy, 'keiner hat sich gemeldet');
  const relay = Object.fromEntries(anonymizerRows(t, {
    ...anonymizer,
    vpn: listed,
    datacenter: listed,
    private_relay: listed,
    public_proxy: unlisted,
    proxy: { detected: true, headers: ['Via'], addresses: ['192.0.2.9'] },
  }));
  assert.match(relay.VPN, /^ja, wegen Private Relay/);
  assert.match(relay.Rechenzentrum, /^ja, wegen Private Relay/);
  assert.match(relay['Öffentlicher Proxy'], /^nein, steht nicht auf der Liste/);
  assert.equal(relay.Proxy, 'ja, er meldet sich mit Via');
  assert.equal(relay['Weitergeleitet für'], '192.0.2.9');
});

test('headers get their names back', () => {
  assert.deepEqual(headerRows({
    HOST: 'x',
    ACCEPT: { TYPE: ['a', 'b'], LANGUAGE: ['de'] },
    SEC: { CH_UA: 'c' },
    VIA: ['d'],
  }), [['HOST', 'x'], ['ACCEPT', 'a, b'], ['ACCEPT-LANGUAGE', 'de'], ['SEC-CH-UA', 'c'], ['VIA', 'd']]);
});

test('a reload names what changed', () => {
  const before = answer();
  const text = (client) => changes(t, before, answer(client), now).replace(/^Um \d\d:\d\d Uhr automatisch aktualisiert\. /, '');
  assert.equal(text({}), 'Adresse, Standort und Provider sind gleich geblieben.');
  assert.equal(text({ blocklist: { ...unlisted, list_time: '2027-01-01T11:00:00+00:00' } }), text({}));
  assert.equal(text({ ip: '192.0.2.8', location: null }), 'Geändert: IP-Adresse (vorher 192.0.2.7), Standort.');
  assert.equal(
    text({ provider: null, blocklist: listed, anonymizer: { ...before.client.anonymizer, tor: listed } }),
    'Geändert: Provider, Sperrliste, Tor, VPN und Proxy.',
  );
});

test('report is plain text', () => {
  assert.equal(
    report(t, 'IP-Info', [['Server', [['IPv4', '192.0.2.7'], ['Port', '1']]], ['Leer', []]]),
    'IP-Info\n\nServer\nIPv4: 192.0.2.7\nPort: 1\n\nLeer\n\nStandort und Provider: IP Geolocation by DB-IP, https://db-ip.com\n',
  );
});

test('place without a city', () => {
  assert.equal(place(texts.en, { country: 'DE', region: null, city: null }), 'Germany');
});

const minute = 60_000;

function page(load = async () => {}) {
  const state = { time: 0, hidden: false, loads: 0, failures: [] };
  state.refresh = refresher({
    load: () => { state.loads += 1; return load(state); },
    failed: (error, shownAt) => state.failures.push([error.message, shownAt]),
    hidden: () => state.hidden,
    maxAge: 30 * minute,
    now: () => state.time,
  });
  return state;
}

test('reloads only after 30 minutes and only in the foreground', async () => {
  const state = page();
  await state.refresh();
  state.time = 29 * minute;
  await state.refresh();
  assert.equal(state.loads, 1);
  state.time = 31 * minute;
  state.hidden = true;
  await state.refresh();
  assert.equal(state.loads, 1);
  state.hidden = false;
  await state.refresh();
  await state.refresh();
  assert.equal(state.loads, 2);
});

test('the first load does not wait for the foreground', async () => {
  const state = page();
  state.hidden = true;
  await state.refresh();
  assert.equal(state.loads, 1);
});

test('several events at once load only once', async () => {
  const state = page();
  await Promise.all([state.refresh(), state.refresh(), state.refresh()]);
  assert.equal(state.loads, 1);
});

test('a failure is reported with the age of the data and tried again', async () => {
  const state = page(async ({ time }) => { if (time !== 5) throw new Error('down'); });
  await state.refresh();
  assert.deepEqual(state.failures, [['down', null]]);
  state.time = 5;
  await state.refresh();
  state.time = 31 * minute;
  await state.refresh();
  await state.refresh();
  assert.deepEqual(state.failures.slice(1), [['down', 5], ['down', 5]]);
  assert.equal(state.loads, 4);
});
