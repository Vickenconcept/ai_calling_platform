# Incoming calls

## Someone calls a shared line

The app looks for the business that last called this person from that line, within **{{callback_days}} days**. That business's agent answers and knows who is calling and what was said before. Nothing about any other business is shared.

If nobody called them, the line's own agent answers if you set one. Otherwise the call is not answered.

## Someone calls a customer's own number

- The agent the owner chose answers.
- A workspace with one live agent gets it set by itself when the number is ready.
- With no agent chosen, people ringing back reach the agent who called them. Strangers are a missed call.

## When calls are not answered

Incoming calls cost money too. When a workspace has no credit, is suspended or is deleted, its agent stops answering. This is checked every hour and when credit is added, and it is put back by itself.

## Someone rings back during a campaign

If they have a proper talk, the tries still waiting for them are cancelled, so they are not called again for nothing.
