/**
 * Bulletin RDC module install SQL (PostgreSQL)
 * Run on module activation (School > Configuration > Modules).
 */

CREATE TABLE IF NOT EXISTS drc_branches (
	id serial PRIMARY KEY,
	syear numeric(4,0) NOT NULL,
	school_id integer NOT NULL,
	domain text,
	heading text,
	subtotal_group text,
	title text NOT NULL,
	max_period numeric(6,2) NOT NULL,
	grade_levels text,
	sort_order numeric,
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp
);

CREATE INDEX IF NOT EXISTS drc_branches_ind ON drc_branches (syear, school_id);

CREATE TABLE IF NOT EXISTS drc_grades (
	id serial PRIMARY KEY,
	syear numeric(4,0) NOT NULL,
	school_id integer NOT NULL,
	student_id integer NOT NULL REFERENCES students(student_id) ON DELETE CASCADE,
	branch_id integer NOT NULL REFERENCES drc_branches(id) ON DELETE CASCADE,
	slot varchar(5) NOT NULL,
	points numeric(6,2) NOT NULL,
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp,
	UNIQUE (student_id, branch_id, slot)
);

CREATE TABLE IF NOT EXISTS drc_conduct (
	id serial PRIMARY KEY,
	syear numeric(4,0) NOT NULL,
	school_id integer NOT NULL,
	student_id integer NOT NULL REFERENCES students(student_id) ON DELETE CASCADE,
	slot varchar(5) NOT NULL,
	application varchar(20),
	conduite varchar(20),
	created_at timestamp DEFAULT current_timestamp,
	updated_at timestamp,
	UNIQUE (syear, school_id, student_id, slot)
);

/* "Class Section" student field (A, B...) for parallel classes: 1ère A, 1ère B. */
DO $$
DECLARE
	fid integer;
BEGIN
	IF NOT EXISTS (SELECT 1 FROM custom_fields WHERE title LIKE 'Class Section|%') THEN
		INSERT INTO custom_fields (type, title, sort_order, category_id)
		VALUES ('text', 'Class Section|fr_FR.utf8:Section (A, B...)', 0.5, 1)
		RETURNING id INTO fid;

		EXECUTE 'ALTER TABLE students ADD COLUMN custom_' || fid || ' text';
	END IF;
END $$;

/* Administrator: all programs. */
INSERT INTO profile_exceptions (profile_id, modname, can_use, can_edit)
SELECT 1, p.modname, 'Y', 'Y'
FROM (VALUES ('Bulletin_RDC/GradeEntry.php'), ('Bulletin_RDC/Bulletins.php'),
	('Bulletin_RDC/Branches.php'), ('Bulletin_RDC/Configuration.php')) AS p(modname)
WHERE NOT EXISTS (SELECT 1 FROM profile_exceptions pe
	WHERE pe.profile_id=1 AND pe.modname=p.modname);

/* Teacher: grade entry and bulletins. */
INSERT INTO profile_exceptions (profile_id, modname, can_use, can_edit)
SELECT 2, p.modname, 'Y', 'Y'
FROM (VALUES ('Bulletin_RDC/GradeEntry.php'), ('Bulletin_RDC/Bulletins.php')) AS p(modname)
WHERE NOT EXISTS (SELECT 1 FROM profile_exceptions pe
	WHERE pe.profile_id=2 AND pe.modname=p.modname);
