# Meridian Digital Hub (Drupal 11 + SQLite)

## Deploy
```bash
chmod +x deploy.sh
./deploy.sh
```
Reset data:
```bash
./deploy.sh --reset
```

## URLs
- Portal: http://127.0.0.1:2034
- Login: http://127.0.0.1:2034/user/login
- Headless API: http://127.0.0.1:2034/jsonapi/node/business_unit

## Credentials
| Role | Username | Password |
|---|---|---|
| Site Administrator | `admin` | `MeridianAdmin!2026` |
| Governance Reviewer | `governance_lead` | `MeridianGov!2026` |
| Division Editor | `content_editor` | `MeridianEdit!2026` |
