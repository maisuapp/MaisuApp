# MaisuApp local MVP

This server is a local prototype for the MaisuApp frontend. It binds only to 127.0.0.1 and stores demo requests and provider applications outside the public web directory.

## Run

```powershell
cd webapp
npm start
```

Open http://localhost:3901.

## Current scope

- Public directory: only profiles explicitly marked as verified are displayed.
- Service requests: stored locally for the current prototype session; they are not delivered to a provider.
- Provider applications: stored as pending verification; never published automatically.
- Translation: limited phrasebook only. AI translation requires a configured provider API.
- Stripe: disabled. No card details are accepted and no payment is processed.

The local JSON store is under `storage/app/maisuapp-local` and must not be committed or served publicly. This local prototype is not the production deployment.
