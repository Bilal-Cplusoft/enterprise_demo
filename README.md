# Enterprise Digital Hub (Drupal 11 + SQLite)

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
- Portal: http://ec2-13-57-227-183.us-west-1.compute.amazonaws.com:2034/
- Login: http://ec2-13-57-227-183.us-west-1.compute.amazonaws.com:2034/user/login
- Headless API: http://ec2-13-57-227-183.us-west-1.compute.amazonaws.com:2034/jsonapi/node/business_unit

## Credentials
| Role | Username | Password |
|---|---|---|
| Site Administrator | `admin` | `PortalAdmin!2026` |
| Governance Reviewer | `governance_lead` | `PortalGov!2026` |
| Division Editor | `content_editor` | `PortalEdit!2026` |
