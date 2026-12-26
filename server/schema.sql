PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 email TEXT NOT NULL UNIQUE,
 password_hash TEXT NOT NULL,
 role TEXT NOT NULL CHECK(role IN ('admin','teacher','student','guardian','accountant')),
 active INTEGER NOT NULL DEFAULT 1,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS settings (
 key TEXT PRIMARY KEY,
 value TEXT NOT NULL,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS students (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE,
 student_code TEXT UNIQUE,
 name TEXT NOT NULL,
 class_name TEXT NOT NULL,
 roll TEXT NOT NULL,
 guardian_name TEXT,
 guardian_phone TEXT,
 guardian_user_id INTEGER REFERENCES users(id),
 status TEXT NOT NULL DEFAULT 'active',
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS staff (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE,
 user_id INTEGER REFERENCES users(id),
 name TEXT NOT NULL,
 designation TEXT NOT NULL,
 phone TEXT,
 joined_on TEXT,
 active INTEGER NOT NULL DEFAULT 1,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS attendance (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
 attendance_date TEXT NOT NULL,
 status TEXT NOT NULL CHECK(status IN ('present','absent','late','leave')),
 note TEXT,
 marked_by INTEGER REFERENCES users(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(student_id, attendance_date)
);
CREATE TABLE IF NOT EXISTS homework (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 class_name TEXT NOT NULL,
 subject TEXT NOT NULL,
 title TEXT NOT NULL,
 description TEXT,
 due_date TEXT,
 created_by INTEGER REFERENCES users(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS exams (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 class_name TEXT NOT NULL,
 exam_date TEXT,
 academic_year TEXT,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS results (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 exam_id INTEGER NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
 student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
 subject TEXT NOT NULL,
 marks REAL NOT NULL CHECK(marks >= 0),
 max_marks REAL NOT NULL DEFAULT 100 CHECK(max_marks > 0),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(exam_id, student_id, subject)
);
CREATE TABLE IF NOT EXISTS fees (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 student_id INTEGER NOT NULL REFERENCES students(id),
 description TEXT NOT NULL,
 amount REAL NOT NULL CHECK(amount >= 0),
 paid_amount REAL NOT NULL DEFAULT 0 CHECK(paid_amount >= 0),
 due_date TEXT,
 status TEXT NOT NULL DEFAULT 'unpaid' CHECK(status IN ('unpaid','partial','paid')),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS notices (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 title TEXT NOT NULL,
 body TEXT NOT NULL,
 audience TEXT NOT NULL DEFAULT 'all',
 published INTEGER NOT NULL DEFAULT 1,
 created_by INTEGER REFERENCES users(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS timetable (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 class_name TEXT NOT NULL,
 weekday TEXT NOT NULL,
 period INTEGER NOT NULL CHECK(period > 0),
 subject TEXT NOT NULL,
 teacher_id INTEGER REFERENCES staff(id),
 starts_at TEXT,
 ends_at TEXT,
 room TEXT,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(class_name,weekday,period)
);
CREATE TABLE IF NOT EXISTS library_books (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 isbn TEXT UNIQUE,
 title TEXT NOT NULL,
 author TEXT,
 category TEXT,
 copies_total INTEGER NOT NULL DEFAULT 1 CHECK(copies_total >= 0),
 copies_available INTEGER NOT NULL DEFAULT 1 CHECK(copies_available >= 0 AND copies_available <= copies_total),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS library_loans (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 book_id INTEGER NOT NULL REFERENCES library_books(id),
 student_id INTEGER NOT NULL REFERENCES students(id),
 issued_on TEXT NOT NULL,
 due_on TEXT NOT NULL,
 returned_on TEXT,
 issued_by INTEGER REFERENCES users(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS inventory_items (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 item_name TEXT NOT NULL,
 category TEXT,
 quantity REAL NOT NULL DEFAULT 0 CHECK(quantity >= 0),
 unit TEXT NOT NULL DEFAULT 'piece',
 notes TEXT,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS audit_logs (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 actor_user_id INTEGER REFERENCES users(id),
 action TEXT NOT NULL,
 entity_type TEXT NOT NULL,
 entity_id TEXT,
 details TEXT,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS schools (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 slug TEXT NOT NULL UNIQUE,
 contact_name TEXT NOT NULL,
 contact_email TEXT NOT NULL,
 contact_phone TEXT NOT NULL,
 country TEXT NOT NULL DEFAULT 'Bangladesh',
 plan TEXT NOT NULL DEFAULT 'Trial' CHECK(plan IN ('Trial','Basic','Standard','Premium')),
 status TEXT NOT NULL DEFAULT 'trial' CHECK(status IN ('trial','active','suspended','expired')),
 trial_started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 trial_ends_at TEXT NOT NULL DEFAULT (datetime('now','+30 days')),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_schools_status_created ON schools(status,created_at);

CREATE TABLE IF NOT EXISTS school_settings (
 school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
 key TEXT NOT NULL,
 value TEXT NOT NULL DEFAULT '',
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(school_id,key)
);

CREATE TABLE IF NOT EXISTS school_classes (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
 class_name TEXT NOT NULL,
 section TEXT,
 academic_year TEXT,
 active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(school_id,class_name,section,academic_year)
);
CREATE INDEX IF NOT EXISTS idx_school_classes_tenant ON school_classes(school_id,active,class_name);

CREATE TABLE IF NOT EXISTS school_subjects (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
 class_id INTEGER,
 subject_name TEXT NOT NULL,
 subject_code TEXT,
 active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(class_id) REFERENCES school_classes(id) ON DELETE SET NULL,
 UNIQUE(school_id,subject_code)
);
CREATE INDEX IF NOT EXISTS idx_school_subjects_tenant ON school_subjects(school_id,active,subject_name);

CREATE TABLE IF NOT EXISTS school_admin_accounts (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER NOT NULL UNIQUE REFERENCES schools(id) ON DELETE CASCADE,
 name TEXT NOT NULL,
 email TEXT NOT NULL UNIQUE,
 password_hash TEXT NOT NULL,
 active INTEGER NOT NULL DEFAULT 1,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_school_admin_accounts_school ON school_admin_accounts(school_id,active);

CREATE TABLE IF NOT EXISTS school_registration_requests (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_name TEXT NOT NULL,
 contact_name TEXT NOT NULL,
 email TEXT NOT NULL,
 phone TEXT NOT NULL,
 country TEXT NOT NULL DEFAULT 'Bangladesh',
 requested_plan TEXT NOT NULL DEFAULT 'Trial',
 status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','contacted','approved','rejected')),
 admin_note TEXT NOT NULL DEFAULT '',
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_school_registration_status ON school_registration_requests(status,created_at);

CREATE INDEX IF NOT EXISTS idx_loans_student ON library_loans(student_id,returned_on);
CREATE INDEX IF NOT EXISTS idx_timetable_class ON timetable(class_name,weekday);

CREATE INDEX IF NOT EXISTS idx_students_class ON students(class_name);
CREATE INDEX IF NOT EXISTS idx_attendance_date ON attendance(attendance_date);
CREATE INDEX IF NOT EXISTS idx_results_exam ON results(exam_id, student_id);
CREATE INDEX IF NOT EXISTS idx_fees_student ON fees(student_id);