# Bulletin RDC

DRC (RDC) grading and the official bulletin, modelled on the primary bulletin form IGE/P.S/004.

## Grading model

- The year has **3 trimesters** (primary) or **2 semesters** (secondary). Set this in *Bulletins RDC > Configuration*.
- Each trimester or semester has **periods** (P1, P2...) and **one exam** (EX1...).
- Each **branch** (subject) has a maximum per period. The exam is worth the sum of the term's periods, and the term is worth twice that.
  For example, with 2 periods of /10, the exam is /20 and the trimester is /40.
- Branches are grouped by **Domaine** (a heading row), an optional **Rubrique** (e.g. FRANÇAIS) and a **Groupe de sous-total**. A *Sous-total* row is printed after each group that has two or more branches.
- Branches can be limited to some classes (grade levels). If none are checked, the branch applies to all classes.

## Programs

| Program | Who | What |
|---|---|---|
| Saisie des points | admin, teacher | Grid of students × branches for one class and one period or exam. Points are checked against the maximum. Application and conduct are entered per period. |
| Imprimer les bulletins | admin, teacher | Bulletin PDF for a whole class or one student. Totals, percentage, rank (place) and class size are computed automatically. |
| Branches et maxima | admin | Branch list. "Charger le modèle" adds the 1st and 2nd year primary branches from the official form. |
| Configuration | admin | Year structure, pass percentage, bulletin header (province, ville, commune, school code) and which student fields hold N° ID, N° permanent and place of birth. |

## Data

Data is stored in `drc_branches`, `drc_grades` (points per student, branch and slot) and `drc_conduct` (application and conduct per period). It does not use the core Grades module tables.

## Known limits (MVP)

- Ranks are computed per grade level, which assumes one class per grade level. If a school has 1ère A and 1ère B, create them as two grade levels.
- Teachers can enter points for any class. A per-class teacher restriction is planned.
- PostgreSQL only.
