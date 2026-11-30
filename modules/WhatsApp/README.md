# WhatsApp

Each school sends WhatsApp messages to parents from **its own WhatsApp Business number**, using the Meta WhatsApp Cloud API.

## Programs

| Program | What |
|---|---|
| Envoyer un message | Pick a message (an approved template, or free text), then the recipients: a class (with section), students absent on a date, or the whole school. A preview shows every message before sending. |
| Historique des envois | Every message with its status: Envoyé, Reçu, Lu, Échec (with Meta's error). |
| Compte WhatsApp de l'école | The school's Phone number ID, WABA ID and access token. Saving tests the connection and fetches the approved templates. |

Recipients are the parents and guardians with custody of each student. The phone number comes from the "WhatsApp" contact (created by the Excel import), then any other contact, then the address phone. Local DRC numbers (08…) are converted to +243.

Placeholders filled in for each parent: `{parent}`, `{eleve}`, `{classe}`, `{ecole}`, `{date}`.

## Setting up a school (one time, done by the school or for it)

1. **Meta Business account:** create one at business.facebook.com and verify the business. Verification raises the sending limits.
2. **Meta app:** at developers.facebook.com, create an app of type *Business* and add the **WhatsApp** product. Add the school's phone number. It must not already be registered on the WhatsApp mobile app.
3. **Access token:** in *Business settings > System users*, create a system user, give it the WhatsApp account, and generate a **permanent token** with `whatsapp_business_messaging` and `whatsapp_business_management`.
4. **Templates:** in *WhatsApp Manager > Message templates*, create templates in French in the *Utility* category. For example:
   - `absence_eleve`: "Bonjour {{1}}, votre enfant {{2}} était absent(e) aujourd'hui ({{3}}). Merci de contacter l'école."
   - `bulletin_disponible`: "Bonjour {{1}}, le bulletin de {{2}} est disponible à l'école."

   Meta usually approves them within minutes to a day.
5. **Connect the school:** in RosarioSIS, open *WhatsApp > Compte WhatsApp de l'école* and enter the Phone number ID, WABA ID and token, then click *Enregistrer et tester la connexion*.
6. **Delivery status (optional):** in the Meta app, under *WhatsApp > Configuration*, set the callback URL and verify token shown on the settings page, and subscribe to `messages`. Enter the app secret so that notifications are signed.

## Rules from WhatsApp to know

- A school can only send a **template** to a parent who hasn't written to it in the last 24 hours. Free text works only inside that 24-hour window.
- Meta charges per template message, at a price set per country and category. Utility messages are the cheapest.
- New numbers start with a daily limit on how many parents they can contact. The limit rises as the number is used well.

## Data and security

The tables are `whatsapp_accounts` (one per school), `whatsapp_templates` and `whatsapp_messages`.
Tokens are stored in the database and never shown again in the interface. Restrict database access and backups accordingly.
`webhook.php` needs no login. It only accepts a request with the school's verify token (GET), and checks the signature (POST) when an app secret is set.

For tests, `$WhatsAppGraphURL` in `config.inc.php` can point the module to a mock of the Graph API.
