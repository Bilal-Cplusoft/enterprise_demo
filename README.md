# Apex Enterprise CMS (Drupal 11 + SQLite)

## Deploy
```bash
chmod +x deploy.sh
./deploy.sh
```
Reset demo data to initial state:
```bash
./deploy.sh --reset
```

## Portal URL
- Site: http://127.0.0.1:2034
- Login: http://127.0.0.1:2034/user/login
- JSON:API: http://127.0.0.1:2034/jsonapi/node/client_reference

## Credentials
| Role | Username | Password |
|---|---|---|
| Site Administrator | `admin` | `ApexAdmin!2026` |
| Executive Reviewer | `exec_reviewer` | `ExecDemo!2026` |
| Proposal Editor | `rfp_editor` | `EditorDemo!2026` |
