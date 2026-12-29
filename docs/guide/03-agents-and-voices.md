# Agents and voices

An agent is the person on the phone: a name, a voice, an opening line, what it knows, what to ask and what never to say.

```flow
Customer saves -> App writes the instructions -> Sent to the voice service -> Live
```

- Saving an agent puts it live. If the voice service cannot be reached, the agent is kept, and the customer is told to press **Go live** again.
- Changes reach the live agent when it is saved again. That includes a voice you added or removed.
- An agent is **not** tied to a phone number. The number is picked for each call.
- An agent in a running campaign cannot be deleted. Pause the campaign first.
- Deleting an agent also deletes its paused and finished campaigns. The calls stay.

## Voices

You add voices on **Platform → Services**. Pick a country, press Play to listen, then Add. The voice joins the list customers choose from. If you remove one, agents using it speak with the standard voice.

Retell AI cannot speak Yoruba, Igbo, Hausa or Swahili. ElevenLabs can.

## Switching the voice service

Pressing **Switch to this** on the Services page moves agents and numbers to the other service in the background. Workspaces set to Nigeria, and Nigerian numbers, stay where they are, because not every service can use Africa's Talking lines.

## Test calls

A test call only rings the customer's own saved phone. There is no way to send it anywhere else. A workspace gets {{test_calls}} an hour, 3 minutes each at most. In the trial they use free minutes; after it they cost the same as any call.
