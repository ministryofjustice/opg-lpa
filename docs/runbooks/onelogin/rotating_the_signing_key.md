# Rotating the One Login signing key

The API signs its requests to GOV.UK One Login (the client assertion and the request object) with a private RSA key. One Login checks those signatures against the public keys we publish at `/.well-known/jwks.json`.

This runbook covers planned rotation in the integration accounts and in production, what to do if a key is leaked, and how to roll back.

## How it works

The keys are in one Secrets Manager secret per account, `<account>/onelogin-signing-keys`, holding JSON:

```json
{
  "current": "-----xxxxxxxxx-----\n...",
  "next": "-----xxxxxxxxx-----\n...",
  "previous": "-----xxxxxxxxx-----\n..."
}
```

- `current` is the key we sign with. It is required.
- `next` and `previous` are optional. Every key in the secret is published in the JWKS, but only `current` signs.
- Each key's ID (`kid`) is worked out from the key itself, so a new key always gets a new ID. Nothing to configure.
- Any other field, a non-RSA key or the same key in two slots is rejected, and One Login sign-in fails until it is fixed.

Why rotation is done in steps:

- One Login caches our public keys for up to 24 hours, but "will only call your JWKS endpoint if its cache does not contain a key that relates to a kid in a received JWT" ([How GOV.UK One Login works](https://docs.sign-in.service.gov.uk/how-gov-uk-one-login-works/)). So it picks up a new key ID as soon as we sign with it.
- The steps are needed because of our own cache, not One Login's. While API containers pick up a change, some have the new secret and some the old one, and One Login may fetch our JWKS from either. So a key must be published everywhere before any container signs with it, and the old key stays published until no container signs with it any more.
- One Login's 24-hour cache only matters for a leaked key: removing a key from our JWKS does not stop One Login trusting it straight away.

The API reads the secret itself and keeps it in memory for up to an hour. Each container has its own copy, so after changing the secret, force a new deployment of the API to pick it up straight away. Waiting an hour also works.

The secret is per account, not per environment, so every environment in that account (for example all the development environments) uses the same keys. Redeploy the API in each of them.

| Account | Account ID | aws-vault profile | One Login environment |
| --- | --- | --- | --- |
| development | 050256574573 | `moj-lpa-dev` | integration |
| preproduction | 987830934591 | `lpa-preprod-breakglass` | integration |
| production | 980242665824 | `lpa-prod-breakglass` | production |

The everyday role can't read this secret in preproduction or production, so those use breakglass, which alerts the team every time it is used. Tell the team before you start.

Don't rotate production while it is in maintenance mode. Maintenance mode redirects `www…/.well-known/jwks.json`, so One Login can't fetch a new key.

## Before you start

Work in a temporary directory, and delete it at the end. It will hold private keys.

```bash
WORKDIR=$(mktemp -d) && cd "$WORKDIR"
```

Save the account you're working in and these helpers to `helpers.sh`:

```bash
cat > helpers.sh <<'HELPERS'
ACCOUNT=development        # or preproduction, production
ACCOUNT_ID=050256574573    # from the table above
SECRET="${ACCOUNT}/onelogin-signing-keys"

# Stop if this session is in a different account
check_account() {
  [ "$(aws sts get-caller-identity --query Account --output text)" = "$ACCOUNT_ID" ] \
    && echo "In $ACCOUNT" || { echo "WRONG ACCOUNT - stop" >&2; return 1; }
}

# Save the secret's current value to keys.json
fetch_keys() {
  aws secretsmanager get-secret-value \
    --secret-id "$SECRET" --query SecretString --output text > keys.json
}

# Check a new value before saving it: only the known slots, and a current key
check_keys() {
  if jq -e 'has("current") and (keys - ["current", "next", "previous"] == [])' "$1" > /dev/null; then
    echo "OK"
  else
    echo "NOT VALID - not saving it" >&2
    return 1
  fi
}

# Save a new value
put_keys() {
  check_account && aws secretsmanager put-secret-value \
    --secret-id "$SECRET" --secret-string "file://$1" --query VersionId --output text
}

# Force a new deployment of the API in every environment in the account
redeploy_api() {
  check_account || return 1
  for cluster in $(aws ecs list-clusters --query 'clusterArns[]' --output text); do
    aws ecs update-service --cluster "$cluster" \
      --service api --force-new-deployment --query 'service.serviceName' --output text
  done
}

# The key IDs an environment publishes, current first
published_kids() {
  curl -s "$1/.well-known/jwks.json" | jq -r '.keys[].kid'
}
HELPERS
```

Run each step below in its own `aws-vault` session, so each step signs in, and alerts for breakglass, only once:

```bash
aws-vault exec moj-lpa-dev -- bash    # or lpa-preprod-breakglass, lpa-prod-breakglass
source helpers.sh && check_account
# ... the step's commands ...
exit
```

`redeploy_api` prints an error for any cluster without an `api` service. That's fine. Wait for the deployments to finish before checking the JWKS. Use the front URL of an environment with One Login enabled. For environments that aren't public, use the JWKS proxy URL that One Login is registered with.

## Planned rotation

Do this in development first, then preproduction, then production. In production, follow the usual change process and let the team know before each step.

### 1. Add the new key as `next`

```bash
fetch_keys
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out new.pem
jq --rawfile next new.pem '.next = $next' keys.json > step1.json
check_keys step1.json && put_keys step1.json
redeploy_api
```

Check that the JWKS now shows two key IDs, and that sign-in still works:

```bash
published_kids https://<front-url>
```

### 2. Switch signing to the new key

Once every environment in the account publishes both keys:

```bash
fetch_keys
jq '.previous = .current | .current = .next | del(.next)' keys.json > step2.json
check_keys step2.json && put_keys step2.json
redeploy_api
```

Check that the JWKS still shows two key IDs, with the new one first, and sign in to confirm it works.

### 3. Once every environment signs with the new key, remove the old key

```bash
fetch_keys
jq 'del(.previous)' keys.json > step3.json
check_keys step3.json && put_keys step3.json
redeploy_api
```

Check that the JWKS shows one key ID, and sign in once more.

### Clean up

```bash
cd - && rm -rf "$WORKDIR"
```

## If a key is leaked

Removing a key from our JWKS does not stop One Login trusting it straight away, because it may have the key cached for up to 24 hours.

1. Contact One Login through the Live Service Hub ([their guidance](https://docs.sign-in.service.gov.uk/before-integrating/set-up-your-public-and-private-keys/#share-your-public-keys-using-a-jwks-endpoint)) and ask them to stop accepting the leaked key. Give them its key ID (from `published_kids`) and the client ID.
2. Replace every key in the secret with a new one:

   ```bash
   openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out new.pem
   jq -n --rawfile current new.pem '{current: $current}' > emergency.json
   check_keys emergency.json && put_keys emergency.json
   redeploy_api
   ```

3. Check that the JWKS shows only the new key ID, and that sign-in works. One Login fetches our JWKS as soon as it sees the new key ID, so there's no wait.
4. Clean up the temporary directory, and raise an incident as usual.

## Rolling back a step

Secrets Manager keeps the previous value as the `AWSPREVIOUS` version. To go back to it:

```bash
aws secretsmanager list-secret-version-ids --secret-id "$SECRET" \
  --query 'Versions[].[VersionId, join(`,`, VersionStages)]' --output text

check_account && aws secretsmanager update-secret-version-stage --secret-id "$SECRET" \
  --version-stage AWSCURRENT --move-to-version-id <AWSPREVIOUS id> --remove-from-version-id <AWSCURRENT id>

redeploy_api
```
