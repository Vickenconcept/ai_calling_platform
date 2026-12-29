# SignalWire setup

SignalWire can sell numbers in the US, Canada, the UK, Australia, Ireland and New Zealand. Choose it under
**Platform → Services → Phone numbers**. It replaces Zernio for those countries; Zernio keeps the rest and Africa's Talking keeps Nigeria.

## Where things stand

| Step | State |
| --- | --- |
| `SIGNALWIRE_SPACE`, `SIGNALWIRE_PROJECT_ID`, `SIGNALWIRE_API_TOKEN` in `.env` | Done. A read-only search returned numbers for the US and the UK. |
| Buying a number through the app | Works with only those three keys. |
| Calling out from a bought number | **Not set up yet.** Needs the two values below. |
| Answering incoming calls | **Not set up yet.** Needs the resource ID below. |

Until calling is set up, a bought number is kept and shows "needs more setup". Once the values are added, press
the number's connect/retry button and it finishes connecting. Do not give such numbers to customers yet: they are charged for a number that cannot call.

## Still to do (about ten minutes, in the SignalWire dashboard)

1. **Outgoing calls.** Resources → Add → Script → SWML Script, named `outgoing`, with:

   ```yaml
   version: 1.0.0
   sections:
     main:
       - connect:
           from: "%{call.from.replace(/^sip:/i, '').replace(/@.*/, '')}"
           to: "%{call.to.replace(/^sip:/i, '').replace(/@.*/, '')}"
   ```

   On its **Addresses & Phone Numbers** tab add a **SIP Address** with a password.
   - the address host (`something.dapp.signalwire.com`) is `SIGNALWIRE_SIP_DOMAIN`
   - the password is `SIGNALWIRE_SIP_PASSWORD`

2. **Incoming calls (optional).** A second SWML script, named `incoming`, with:

   ```yaml
   version: 1.0.0
   sections:
     main:
       - connect:
           to: "sip:%{call.to}@sip.retellai.com;transport=tcp"
   ```

   Its ID (the long code in the page address) is `SIGNALWIRE_INBOUND_RESOURCE_ID`.

3. Add the three values to `.env`, restart `composer run dev`, then connect the number again.

## Things not confirmed

- `from` must be the bare phone number. Retell sends it as `sip:+1…@sip.retellai.com`, and passing that straight through made SignalWire log "No valid devices" and drop the call, so the script strips the `sip:` and `@host` parts, the same as it does for `to`.
- SignalWire publishes no Retell guide. The incoming script and the outgoing path follow its ElevenLabs guide.
- Outside the US and Canada, SignalWire must enable international services for the account first (a request form, not in trial mode), and each country must be ticked under Space Settings → Geographic Permissions. No prices or identity-check rules for those countries are published; the app assumes $0.50 a month and charges customers at least the minimum number fee.
- A new number is held for about 14 days before it can be released, so a number bought for a test keeps costing until then.
- The inbound `phone_route_id` field is assumed to be the number's ID. It is not documented, so a failure there is recorded on the admin Errors page and outgoing calls still work.
- Replace the API token after setup: it was pasted into a chat.

Sources: [API authorization](https://signalwire.com/docs/apis/authorization), [international services](https://signalwire.com/docs/platform/how-to-enable-international-services.md), [ElevenLabs guide](https://signalwire.com/docs/platform/ai/elevenlabs), [pricing](https://signalwire.com/pricing/voice).
