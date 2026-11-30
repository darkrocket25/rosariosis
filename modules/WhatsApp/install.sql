/**
 * WhatsApp module install SQL (PostgreSQL)
 */

/* One WhatsApp Business account per school. */
CREATE TABLE IF NOT EXISTS whatsapp_accounts (
	school_id integer PRIMARY KEY,
	phone_number_id varchar(50),
	waba_id varchar(50),
	access_token text,
	app_secret text,
	verify_token varchar(100),
	api_version varchar(10),
	display_phone varchar(50),
	verified_name text,
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp
);

/* Approved message templates, synced from Meta. */
CREATE TABLE IF NOT EXISTS whatsapp_templates (
	id serial PRIMARY KEY,
	school_id integer NOT NULL,
	name varchar(512) NOT NULL,
	language varchar(20) NOT NULL,
	category varchar(50),
	body text,
	params integer DEFAULT 0,
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp,
	UNIQUE (school_id, name, language)
);

/* Every message sent, with its delivery status (updated by the webhook). */
CREATE TABLE IF NOT EXISTS whatsapp_messages (
	id serial PRIMARY KEY,
	school_id integer NOT NULL,
	syear numeric(4,0) NOT NULL,
	student_id integer,
	person_id integer,
	phone varchar(30) NOT NULL,
	template_name varchar(512),
	body text,
	wamid varchar(200),
	status varchar(20) NOT NULL,
	error text,
	sent_by integer,
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp
);

CREATE INDEX IF NOT EXISTS whatsapp_messages_wamid_ind ON whatsapp_messages (wamid);
CREATE INDEX IF NOT EXISTS whatsapp_messages_school_ind ON whatsapp_messages (school_id, created_at);

INSERT INTO profile_exceptions (profile_id, modname, can_use, can_edit)
SELECT 1, p.modname, 'Y', 'Y'
FROM (VALUES ('WhatsApp/Send.php'), ('WhatsApp/History.php'), ('WhatsApp/Settings.php')) AS p(modname)
WHERE NOT EXISTS (SELECT 1 FROM profile_exceptions pe
	WHERE pe.profile_id=1 AND pe.modname=p.modname);
