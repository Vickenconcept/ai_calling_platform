# Regional voices

The goal is an agent that sounds local wherever it calls. `config/voice_profiles.php` covers many countries plus
international voices; add a row there to add a country. Most non-US entries are `unverified` until someone
listens to them. The notes below use Nigeria as the first worked example.
`config/voice_profiles.php` defines profiles; each records per provider what is really possible.

| Profile | Language | Retell today (to verify) |
|---|---|---|
| ng-english-female / male | Nigerian English | `approximate`: closest English locale (en-GB), no verified Nigerian-accent voice chosen yet |
| ng-pidgin | Nigerian Pidgin | `unverified`: speaks English prompts; true Pidgin quality unknown |
| ng-yoruba, ng-igbo, ng-hausa | native languages | `unsupported` on Retell as far as is known; needs a different voice stack |

`voice_id` is `null` everywhere real until someone auditions voices. **Open items (need a human ear and vendor
confirmation, not code):**
1. Audition Retell's voice list and any imported third-party voices (ElevenLabs/Cartesia custom voices) for Nigerian English; fill in `voice_id`.
2. Test whether Retell's multilingual mode handles Pidgin acceptably.
3. For Yoruba, Igbo and Hausa evaluate a second voice-agent provider (register it as another `VoiceAgentProvider`), or a custom voice/ASR pipeline.
4. Confirm with a live call that PressOne Signals can reach Retell over SIP with acceptable audio quality and latency from Nigeria.
