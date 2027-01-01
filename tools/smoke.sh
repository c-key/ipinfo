#!/usr/bin/env bash
# Checks what only Apache can show: .htaccess, headers and hidden files. Expects the container from docker/compose.yml.
set -u
base=http://127.0.0.1:8114
failed=0

# expect <name> <pattern> <curl arguments>: the pattern must match the status line or a header.
expect() {
  local name=$1 pattern=$2 headers
  shift 2
  headers=$(curl -s --path-as-is -i "$@" | tr -d '\r' | sed '/^$/q')
  report "$name" "$pattern" "$headers"
}

report() {
  if grep -qiE "$2" <<<"$3"; then
    echo "ok   $1"
  else
    echo "FAIL $1"
    echo "$3"
    failed=1
  fi
}

# An earlier run may have used up the limit of this minute.
wait=$(curl -s -i "$base/api" | tr -d '\r' | sed -n 's/^retry-after: //Ip')
[ -z "$wait" ] || sleep "$wait"

expect 'answers with JSON' '^content-type: application/json' "$base/api"
expect 'answers below /api' '^HTTP/1.1 200' "$base/api/abc?xyz=1"
expect 'address as text' '^content-type: text/plain' "$base/api/ip"
expect 'address as JSON' '^content-type: application/json' "$base/api/ip.json"
expect 'address as YAML' '^content-type: application/yaml' "$base/api/ip.yaml"
expect 'unknown format' '^HTTP/1.1 404' "$base/api/ip.xml"
expect 'page' '^content-type: text/html' "$base/"
expect 'page has a policy' "^content-security-policy: default-src 'none'; script-src 'self'" "$base/"
expect 'page may ask both subdomains' "connect-src 'self' v4.localhost:8114 v6.localhost:8114;" -H 'Host: localhost:8114' "$base/"
expect 'page may read v4' '^access-control-allow-origin: https://ip.example.org$' \
  -H 'Host: v4.ip.example.org' -H 'X-Forwarded-Proto: https' "$base/api/ip.json"
expect 'v6 leads to the page' '^location: https://ip.example.org/$' -H 'Host: v6.ip.example.org' -H 'X-Forwarded-Proto: https' "$base/"
for script in page.js describe.js texts.js; do
  expect "script $script" '^content-type: (text|application)/javascript' "$base/$script"
done
expect 'English page' '^content-type: text/html' "$base/en.html"
expect 'map' '^content-type: image/svg' "$base/world.svg"
expect 'state of the files' '^HTTP/1.1 (200|503)' "$base/api/status"
expect 'api.php still works' '^HTTP/1.1 200' "$base/api.php"
expect 'other names do not exist' '^HTTP/1.1 404' "$base/apix"
expect 'only reads' '^HTTP/1.1 405' -X POST "$base/api"
expect 'is not cached' '^cache-control: no-store' "$base/api"
expect 'content security policy' "^content-security-policy: default-src 'none'" "$base/api"
expect 'redirects to HTTPS' '^location: https://ip.example.org/api\?a=1' -H 'Host: ip.example.org' "$base/api?a=1"
expect 'HSTS with HTTPS' '^strict-transport-security: max-age=31536000' -H 'X-Forwarded-Proto: https' "$base/api"
expect 'hides .user.ini' '^HTTP/1.1 404' "$base/.user.ini"
expect 'hides data' '^HTTP/1.1 (400|404)' "$base/../data/"
expect 'hides source' '^HTTP/1.1 (400|404)' "$base/../src/Domain/IpAddress.php"

report 'German page without a language' '<html lang="de">' "$(curl -s "$base/")"
report 'German page when German is accepted' '<html lang="de">' "$(curl -s -H 'Accept-Language: en-GB,de;q=0.5' "$base/")"
report 'English page for others' '<html lang="en">' "$(curl -s -H 'Accept-Language: fr,en;q=0.8' "$base/")"
report 'state names the files' '"files":\{"tor":\{"current":(true|false),"time":' "$(curl -s "$base/api/status")"

body=$(curl -s -H 'Cookie: id=secret' -H 'X-Forwarded-For: 127.0.0.1' "$base/api")
report 'uses the ID of the Apache log' '"id":"[A-Za-z0-9@_-]{27}"' "$body"
report 'hides cookies' '"COOKIE":"\[hidden\]"' "$body"
report 'does not look up header addresses' '"127.0.0.1":\{"ip":"127.0.0.1","hostname":null' "$body"

headers=$(curl -s -i "$base/api" | tr -d '\r' | sed '/^$/q')
if grep -qiE '^(x-powered-by|server: .*[0-9])' <<<"$headers"; then
  echo 'FAIL hides the PHP version'
  failed=1
else
  echo 'ok   hides the PHP version'
fi
# Two minutes' worth of requests, because the minute may change in between.
seq 121 | xargs -P 8 -I{} curl -s -o /dev/null "$base/api"
expect 'limits requests' '^retry-after: [0-9]+' "$base/api"
exit $failed
