/** Turns the answer of /api into texts. Nothing here touches the page, so Node can test it. "t" holds the texts of one language. */

export const isV6 = (ip) => ip.includes(':');

const dateTime = (t, time) => new Date(time).toLocaleString(t.locale);

export function place(t, location) {
  const country = location?.country && new Intl.DisplayNames(t.locale, { type: 'region' }).of(location.country);
  return [location?.city, location?.region, country].filter(Boolean).join(', ') || t.unknown;
}

function listed(t, { detected, list_time: time }, yes = t.yes, no = t.no) {
  if (detected === null) {
    return time ? t.notChecked : t.listMissing;
  }
  return t.listTime(detected ? yes : no, dateTime(t, time));
}

/** The other address is undefined while the page still asks for it and null when there is none. */
export function serverRows(t, { client, connection, request }, other) {
  const mac = client.mac_address ?? other?.mac_address;
  const hasV6 = [client.ip, other?.ip].some((ip) => ip && isV6(ip));
  return [
    [isV6(client.ip) ? 'IPv6' : 'IPv4', client.ip],
    [isV6(client.ip) ? 'IPv4' : 'IPv6', other === undefined ? t.checking : other?.ip ?? t.noOtherAddress],
    [t.mac, mac ? t.macFound(mac) : hasV6 && t.macMissing],
    [t.hostname, client.ips[client.ip]?.hostname ?? t.noHostname],
    [t.location, place(t, client.location)],
    [t.provider, client.provider ? `${client.provider.name ?? t.unknown} (AS${client.provider.asn})` : t.unknown],
    [t.blocklist, listed(t, client.blocklist, t.blocklistYes) + (client.blocklist.detected ? `. ${t.blocklistReason}` : '')],
    [t.port, client.port],
    [t.browser, client.browser && `${client.browser.name} ${client.browser.version}`],
    [t.os, client.os],
    [t.device, t.devices[client.device]],
    [t.protocol, connection.http],
    [t.encryption, connection.tls && `${connection.tls}, ${connection.cipher}`],
    [t.time, dateTime(t, request.time)],
  ];
}

export function anonymizerRows(t, { tor, vpn, datacenter, private_relay: relay, public_proxy: openProxy, proxy }) {
  return [
    ['Tor', listed(t, tor)],
    [t.relay, listed(t, relay)],
    // The other lists contain most relay addresses too, because Apple rents them from large networks.
    [t.vpn, listed(t, vpn, relay.detected ? t.yesRelay : t.vpnYes, t.vpnNo)],
    [t.datacenter, listed(t, datacenter, relay.detected ? t.yesRelay : t.datacenterYes)],
    [t.openProxy, openProxy && listed(t, openProxy, t.yes, t.openProxyNo)],
    [t.proxy, proxy.detected ? t.proxyYes(proxy.headers.join(', ')) : t.proxyNo],
    [t.forwardedFor, proxy.addresses.join(', ')],
  ];
}

export function headerRows(tree) {
  return Object.entries(tree).flatMap(([first, value]) => (
    typeof value === 'string'
      ? [[first, value]]
      : Object.entries(value).map(([rest, inner]) => [
        rest === '0' || (first === 'ACCEPT' && rest === 'TYPE') ? first : `${first}-${rest.replaceAll('_', '-')}`,
        [inner].flat().join(', '),
      ])
  ));
}

/** "+05:30" becomes 330. */
function toMinutes(offset) {
  const [hours, minutes] = offset.slice(1).split(':').map(Number);
  return (offset.startsWith('-') ? -1 : 1) * (hours * 60 + minutes);
}

/** Both values are minutes relative to this device, the smaller one first. */
function difference(t, from, to) {
  const hours = (minutes) => (Math.abs(minutes) / 60).toLocaleString(t.locale);
  const unit = (minutes) => `${Math.abs(minutes) === 60 ? t.hour : t.hours} ${minutes < 0 ? t.earlier : t.later}`;
  if (from < 0 && to > 0) {
    return t.between(`${hours(from)} ${unit(from)}`, `${hours(to)} ${unit(to)}`);
  }
  const [near, far] = from < 0 ? [to, from] : [from, to];
  return `${near === far ? hours(near) : `${hours(near)} ${t.to} ${hours(far)}`} ${unit(far)}`;
}

/**
 * Compares offsets instead of names, because many zones share the same time.
 * "now" is in milliseconds, "own" is the offset of this device in minutes, for example 60 for +01:00.
 */
export function timeZoneRows(t, location, now, own) {
  if (!location?.utc_offsets.length) {
    return [];
  }
  const offsets = location.utc_offsets.map(toMinutes);
  if (offsets.includes(own)) {
    return [[t.timeZone, t.sameTime]];
  }
  const join = (values) => (values.length > 2 ? `${values[0]} ${t.to} ${values.at(-1)}` : values.join(` ${t.and} `));
  const clock = (offset) => new Date(now + offset * 60000)
    .toLocaleString(t.locale, { timeZone: 'UTC', weekday: 'short', hour: '2-digit', minute: '2-digit' });
  const pad = (number) => String(Math.trunc(Math.abs(number))).padStart(2, '0');
  return [
    [t.timeZone, t.otherTime(
      `UTC${own < 0 ? '-' : '+'}${pad(own / 60)}:${pad(own % 60)}`,
      join(location.utc_offsets.map((offset) => `UTC${offset}`)),
    )],
    [t.timeDifference, t.there(difference(t, offsets[0] - own, offsets.at(-1) - own))],
    [t.localTime, join(offsets.map(clock))],
  ];
}

/** Names what a reload changed. The times of the lists are left out, because they change several times a day. */
export function changes(t, before, after, now) {
  const facts = ({ client }) => [
    [t.address, client.ip],
    [t.location, place(t, client.location)],
    [t.provider, client.provider?.name ?? t.unknown],
    [t.blocklist, client.blocklist.detected],
    [t.anonymizer, Object.values(client.anonymizer).map((check) => check.detected).join()],
  ];
  const old = facts(before);
  const changed = facts(after).flatMap(([name, value], index) => (value === old[index][1]
    ? []
    : [index === 0 ? `${name} (${t.before(old[0][1])})` : name]));
  return t.updated(new Date(now).toLocaleTimeString(t.locale, { timeStyle: 'short' }))
    + (changed.length ? t.changed(changed.join(', ')) : t.unchanged);
}

/** Plain text for an email. Sections are pairs of a heading and its rows. */
export function report(t, title, sections) {
  const blocks = sections.map(([heading, rows]) => [heading, ...rows.map(([name, value]) => `${name}: ${value}`)].join('\n'));
  return `${[title, ...blocks, t.source].join('\n\n')}\n`;
}

/**
 * Returns a function for the start and for every return of the visitor. It loads only when the data is missing or old.
 * "hidden" tells whether the page is in the background, "failed" gets the error and the time of the data still shown.
 */
export function refresher({ load, failed, hidden, maxAge, now = Date.now }) {
  let shownAt = null;
  let loading = false;
  return async () => {
    if (loading || (shownAt !== null && (hidden() || now() - shownAt < maxAge))) {
      return;
    }
    loading = true;
    try {
      await load();
      shownAt = now();
    } catch (error) {
      failed(error, shownAt);
    } finally {
      loading = false;
    }
  };
}
