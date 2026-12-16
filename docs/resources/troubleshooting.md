# Troubleshooting

Common issues and how to resolve them. The plugin logs every request; if you have the Logging Library installed, check **Formie REST API → Logs** for per-request detail (partial key, endpoint, IP, status).

## Why are some labels still in English after I select Bokmål?

Check that your account **Language** is Norwegian Bokmål. Changing the formatting locale alone leaves the interface language unchanged. If you use custom translations, check the [Bokmål override path](translations.md) for this plugin. Shared controls use `translations/nb/lindemannrock-base.php`.

## 401 — invalid or missing API key

- Confirm the `X-API-Key` header is present and spelled exactly.
- Confirm the key is **enabled** and not **expired** (Formie REST API → API Keys). Disabled and expired keys both return a generic 401.
- If you rotated the key, make sure the consumer has the new value — the old one is gone for good.

## 401 — missing or invalid request signature

The key has **Require signing** on. Each request must include `X-Timestamp` and `X-Signature`.

1. Check the signature base is exactly `METHOD\nPATH_WITH_QUERY\nTIMESTAMP\nBODY` (literal newlines).
2. **Sort query parameters alphabetically before signing.** A CDN/proxy may reorder them, which breaks an unsorted signature once there are two or more out-of-order params.
3. Check client and server clocks — a timestamp more than 5 minutes off is rejected.
4. Confirm you're signing with the **signing secret**, not the API key.

See [Authentication → HMAC request signing](../developers/authentication.md#hmac-request-signing).

## 401 — IP not allowed

The key has an IP whitelist and the request came from an IP outside it.

- Confirm the client's real public IP is in the key's whitelist (single IP or CIDR).
- **Behind a CDN/proxy?** `getUserIP()` may be seeing the proxy's IP, not the client's. Configure Craft's [`trustedHosts`](https://craftcms.com/docs/5.x/reference/config/general.html#trustedhosts) and proxy headers so the real client IP is detected.

## 403 — permission / form not allowed

The key authenticated but isn't allowed to do this.

- **Submissions endpoint returns 403:** the key has **Read submissions** off. Turn it on (or use a key that has it).
- **A specific form returns 403:** the form is outside the key's **Allowed forms** list. Add it, or use **All forms**. (An out-of-scope form returns 403 whether or not it exists.)

## 429 — rate limit exceeded

The key used its hourly budget. Check the `X-RateLimit-Remaining` and `X-RateLimit-Reset` headers and back off until the reset time. Raise the key's **Rate limit** if the budget is genuinely too low. See [Rate limiting](../developers/rate-limiting.md).

## 400 — invalid date filter

`dateFrom` / `dateTo` must be `YYYY-MM-DD`, `YYYY-MM-DD HH:MM:SS`, or ISO 8601. Anything else returns `400`. A date-only `dateTo` is inclusive of the whole day.

## 400 — invalid pagination

Production list endpoints accept `limit` from `1` through `100` and `offset` greater than or equal to `0`. The devMode submissions endpoint accepts the same `limit` range and a `page` greater than or equal to `1`.

Send whole integers only. Empty values, decimals, negative values, zero where the minimum is one, and limits above 100 return `400`; values are not silently clamped. For larger result sets, request at most 100 items at a time and advance `offset` (production) or `page` (devMode).

## 400 — form handle not found

The submissions endpoint's `formHandle` filter doesn't match any form. Check the handle (the slug, not the title) and that the form exists.

## Submissions are missing from the response

The API **always excludes** incomplete (draft) and spam submissions — that's the fixed contract, with no opt-in to include them. If a submission is missing, confirm it's complete and wasn't flagged as spam by a captcha/Akismet integration.

## Test endpoints (`/api/test/formie/*`) return 404

The `/api/test/formie/*` endpoints only register when Craft `devMode` is on. Use the production `/api/v1/formie/*` endpoints, or enable `devMode` locally. The in-CP [Testing tools](testing-tools.md) page works either way because it calls the production endpoints.

## Settings → Test shows an input or connection error

The in-CP testing tool validates detail identifiers before contacting the API. Form and submission IDs must be positive whole numbers; a form handle may contain letters, numbers, underscores, and hyphens. Correct the reported input and run the test again.

Connection, DNS, TLS, and timeout errors mean the local Craft process could not complete the request to its configured site URL. Confirm the current site's base URL is reachable from the PHP container, then check local DNS, certificates, and firewall rules. API responses such as `401`, `403`, `404`, and `429` are not connection errors: the result pane keeps their real status, headers, and body for diagnosis.

## No forms or submissions come back

- Confirm Formie has forms, and that the key's **Allowed forms** actually includes them.
- For submissions, confirm there are completed, non-spam submissions for the form and within any date filter.

## A form or API key is missing from API-key management

The form checklist and API-key list follow the current Control Panel user's Formie submission permissions. A limited user sees only permitted forms and only keys whose entire form scope they may manage.

Grant Formie's global **View submissions** permission to expose every form, every key, and the **All forms** option. Alternatively, grant the matching per-form submission permission for every form on the key. Opening a broader key by direct URL, or trying to save, enable, disable, or revoke it (including bulk actions), returns `403` explaining that the key includes forms outside the user's Formie submission access.

The plugin does not silently remove those forms. Have an operator with sufficient Formie access update the key instead.

## API-key create or edit returns 403

The API-key list and its actions use separate Craft permissions. **Manage API keys** opens the filtered list only; it does not grant create, edit, status-change, or revoke controls.

- Add **Create API keys** for the create page and new-key saves.
- Add **Edit API keys** for existing-key pages, saves, and enable/disable actions.
- Add **Revoke API keys** for single and bulk revocation.

Each child capability also requires **Manage API keys**. Formie's submission permissions independently restrict which forms and keys the operator can manage, as described above.

## API-key expiry will not save

**Valid until** accepts a valid date and time, or an empty value for no expiry. Malformed non-empty input is rejected and shown again so it can be corrected; it is never silently converted to “no expiry.”

## Console API-key creation reports an unknown form handle

Every explicit `--forms` handle must exist in Formie's current form catalogue. Correct or remove every reported handle and retry; mixed known/unknown input creates no key. Repeated valid handles are deduplicated. Use `--forms=*` for all current and future forms, or omit the option only when creating a disabled key.
