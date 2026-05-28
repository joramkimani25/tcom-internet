# tcom-internet

TCOM Internet customer platform for TonyComm Group Ltd (Nakuru, Kenya).

## Stack

- **Mobile** — Expo/React Native app (`mobile/`)
- **API** — Node.js/Express customer API (`api/`) — auth, billing, M-Pesa, plans, loyalty, chat, tickets
- **SmartOLT proxy** — optional OLT tools (`server.js`, `services/`)

## Quick start

### API

```bash
cd api
cp .env.example .env   # configure DB, JWT, Gemini, M-Pesa, etc.
npm install
npm start
```

Default port: `3001` (production VPS often uses `3500`).

### Mobile

```bash
cd mobile
npm install
npx expo start
```

Set the API base URL in `mobile/src/api/client.js`.

## Environment

Do not commit `.env` files. Copy from `.env.example` and fill in:

- Remote/local MySQL credentials
- `JWT_SECRET`
- `GEMINI_API_KEY` (AI chat)
- M-Pesa Daraja keys
- SmartOLT API keys

## License

Private — TonyComm Group Ltd.
