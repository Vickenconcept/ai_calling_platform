# The life of a call

```flow
Picked -> Checked again -> Dialed -> Talking -> Report arrives -> Result -> Billed -> Read by AI
```

1. **Picked.** The person is marked as taken, so no one else can pick them. The number to call from is chosen.
2. **Dialed.** The voice service rings the person through the carrier's line. With Africa's Talking it is the other way round: the carrier rings them, then joins the agent to the call.
3. **Talking.** The call has a time limit. When credit is low the limit is shorter, so a call cannot run far past what is left.
4. **Report.** The voice service sends back how it went: length, words spoken, summary and recording.
5. **Result.** The app decides the outcome, such as interested, no answer or booked.
6. **Afterwards.** The call is billed, then read for complaints, requests and appointments. Each of these is separate, so one failing does not stop the others.

## What happens to the person

| Outcome | What happens next |
|---|---|
| No answer, voicemail, failed | Tried again later, until the tries run out |
| Asked for a callback | Tried again |
| Interested, booked, not interested, wrong number | Finished |
| Asked not to be called | Finished, and never called again by this workspace |

## Protection against calling twice

- Only one worker can dial a given call.
- If the service does not answer when asked to dial, the app does **not** dial again at once, because the phone may already be ringing. It counts as a try and waits its usual time.

## When the report never arrives

After 30 minutes the app asks the voice service how the call ended, then records and bills it as usual. If the service is down, it keeps asking for up to 6 hours. Retell AI and ElevenLabs can answer this; SignalWire AI cannot, so such a call is closed as failed.
