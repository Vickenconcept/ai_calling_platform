# The big picture

This app lets a business have an AI agent call people for them, and answer when people call. The customer never deals with phone companies or AI services: they sign up, make an agent, add contacts and press Start.

```flow
Customer -> Agent -> Contacts -> Campaign -> Calls -> Results
```

## Who does what

- **The customer** has a *workspace*. Everything they make (agents, contacts, campaigns, calls, credit) belongs to that workspace, and no other workspace can see it.
- **You, the admin**, choose the services behind the app, set prices, own the shared numbers and help customers.
- **The phone carrier** (SignalWire, Zernio or Africa's Talking) owns the number and the phone line.
- **The AI voice service** (Retell AI, ElevenLabs or SignalWire AI) talks and listens on the call.
- **OpenAI** reads finished calls and answers questions about them.
- **Paystack** takes payments.

Customers never see the names of these services, and never see your shared numbers.

## The rule the app is built on

Each part works on its own. When one service fails, only that part stops, the failure is written on **Platform → Errors**, and it is tried again. A payment problem never stops calls. A problem reading a call never stops billing. One customer's broken campaign never stops another's.
