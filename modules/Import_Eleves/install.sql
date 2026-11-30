/**
 * Import Eleves module install SQL (PostgreSQL)
 *
 * Creates the "Place of Birth" and "Permanent Number" student fields
 * (General Info tab) if missing. They are used by the import and the DRC bulletin.
 */

DO $$
DECLARE
	fid integer;
BEGIN
	IF NOT EXISTS (SELECT 1 FROM custom_fields WHERE title LIKE 'Place of Birth|%') THEN
		INSERT INTO custom_fields (type, title, sort_order, category_id)
		VALUES ('text', 'Place of Birth|fr_FR.utf8:Lieu de naissance', 4.5, 1)
		RETURNING id INTO fid;

		EXECUTE 'ALTER TABLE students ADD COLUMN custom_' || fid || ' text';
	END IF;

	IF NOT EXISTS (SELECT 1 FROM custom_fields WHERE title LIKE 'Permanent Number|%') THEN
		INSERT INTO custom_fields (type, title, sort_order, category_id)
		VALUES ('text', 'Permanent Number|fr_FR.utf8:N° permanent', 3.5, 1)
		RETURNING id INTO fid;

		EXECUTE 'ALTER TABLE students ADD COLUMN custom_' || fid || ' text';
	END IF;
END $$;

INSERT INTO profile_exceptions (profile_id, modname, can_use, can_edit)
SELECT 1, 'Import_Eleves/ImportStudents.php', 'Y', 'Y'
WHERE NOT EXISTS (SELECT 1 FROM profile_exceptions
	WHERE profile_id=1 AND modname='Import_Eleves/ImportStudents.php');
