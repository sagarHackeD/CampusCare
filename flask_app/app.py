import os
import sqlite3
from datetime import datetime
from functools import wraps
from pathlib import Path

from flask import Flask, flash, g, redirect, render_template, request, send_from_directory, session, url_for
from werkzeug.security import check_password_hash, generate_password_hash
from werkzeug.utils import secure_filename

BASE_DIR = Path(__file__).resolve().parent
ROOT_DIR = BASE_DIR.parent
DATABASE = BASE_DIR / "campuscare.db"
UPLOAD_DIR = BASE_DIR / "uploads"
ALLOWED_EXTENSIONS = {"jpg", "jpeg", "png", "webp"}

app = Flask(__name__)
app.secret_key = os.environ.get("SECRET_KEY", "change-this-secret-key-for-production")
app.config["MAX_CONTENT_LENGTH"] = 5 * 1024 * 1024


def get_db():
    if "db" not in g:
        g.db = sqlite3.connect(DATABASE)
        g.db.row_factory = sqlite3.Row
    return g.db


@app.teardown_appcontext
def close_db(_error=None):
    db = g.pop("db", None)
    if db is not None:
        db.close()


def init_db():
    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    db = sqlite3.connect(DATABASE)
    db.executescript(
        """
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'user'
                CHECK (role IN ('user', 'official')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS complaints (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            category TEXT NOT NULL,
            description TEXT NOT NULL,
            location TEXT NOT NULL,
            latitude REAL,
            longitude REAL,
            photo_path TEXT,
            status TEXT NOT NULL DEFAULT 'submitted'
                CHECK (status IN ('submitted', 'acknowledged', 'in_progress', 'resolved', 'rejected')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS complaint_updates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            complaint_id INTEGER NOT NULL,
            official_id INTEGER,
            status TEXT NOT NULL,
            message TEXT NOT NULL,
            photo_path TEXT,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
            FOREIGN KEY (official_id) REFERENCES users(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            complaint_id INTEGER NOT NULL UNIQUE,
            user_id INTEGER NOT NULL,
            rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
            comment TEXT,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );
        """
    )
    db.commit()
    db.close()


@app.template_filter("status_name")
def status_name(status):
    return status.replace("_", " ").title()


@app.template_filter("display_date")
def display_date(value):
    try:
        return datetime.strptime(value, "%Y-%m-%d %H:%M:%S").strftime("%b %d, %Y · %I:%M %p")
    except (TypeError, ValueError):
        return str(value)


def login_required(role=None):
    def decorator(view):
        @wraps(view)
        def wrapped(*args, **kwargs):
            user = session.get("user")
            if not user:
                return redirect(url_for("login"))
            if role and user["role"] != role:
                target = "official" if user["role"] == "official" else "complaints"
                return redirect(url_for(target))
            return view(*args, **kwargs)
        return wrapped
    return decorator


def save_upload(field_name):
    file = request.files.get(field_name)
    if not file or not file.filename:
        return None
    original_name = secure_filename(file.filename)
    extension = original_name.rsplit(".", 1)[-1].lower() if "." in original_name else ""
    if extension not in ALLOWED_EXTENSIONS:
        raise ValueError("Please upload a JPG, PNG, or WebP image.")
    filename = f"{os.urandom(12).hex()}.{extension}"
    file.save(UPLOAD_DIR / filename)
    return f"uploads/{filename}"


@app.route("/style.css")
def style():
    return send_from_directory(BASE_DIR, "style.css")


@app.route("/uploads/<path:filename>")
def uploaded_file(filename):
    return send_from_directory(UPLOAD_DIR, filename)


@app.route("/")
@login_required()
def home():
    if session["user"]["role"] == "official":
        return redirect(url_for("official"))
    return redirect(url_for("complaints"))


@app.route("/register", methods=["GET", "POST"])
def register():
    if session.get("user"):
        return redirect(url_for("home"))
    error = ""
    if request.method == "POST":
        name = request.form.get("full_name", "").strip()
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        if not name or "@" not in email or len(password) < 6:
            error = "Enter your name, a valid email, and a password of at least 6 characters."
        else:
            db = get_db()
            if db.execute("SELECT id FROM users WHERE email = ?", (email,)).fetchone():
                error = "An account with that email already exists."
            else:
                db.execute(
                    "INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)",
                    (name, email, generate_password_hash(password)),
                )
                db.commit()
                flash("Account created. You can now sign in.", "success")
                return redirect(url_for("login"))
    return render_template("register.html", error=error)


@app.route("/login", methods=["GET", "POST"])
def login():
    if session.get("user"):
        return redirect(url_for("home"))
    error = ""
    if request.method == "POST":
        email = request.form.get("email", "").strip().lower()
        password = request.form.get("password", "")
        user = get_db().execute(
            "SELECT id, full_name, email, password_hash, role FROM users WHERE email = ?",
            (email,),
        ).fetchone()
        if user and check_password_hash(user["password_hash"], password):
            session.clear()
            session["user"] = {
                "id": user["id"],
                "full_name": user["full_name"],
                "email": user["email"],
                "role": user["role"],
            }
            return redirect(url_for("official" if user["role"] == "official" else "complaints"))
        error = "Email or password is incorrect."
    return render_template("login.html", error=error)


@app.route("/logout")
def logout():
    session.clear()
    return redirect(url_for("login"))


@app.route("/complaints", methods=["GET", "POST"])
@login_required("user")
def complaints():
    db = get_db()
    user_id = session["user"]["id"]
    categories = ["Roads & pathways", "Water & plumbing", "Electrical", "Cleanliness", "Buildings", "Other"]
    error = ""

    if request.method == "POST" and request.form.get("action") == "submit_complaint":
        title = request.form.get("title", "").strip()
        category = request.form.get("category", "").strip()
        description = request.form.get("description", "").strip()
        location = request.form.get("location", "").strip()
        latitude = request.form.get("latitude", "").strip()
        longitude = request.form.get("longitude", "").strip()
        if not title or not description or not location or category not in categories:
            error = "Please complete the title, category, description, and location."
        else:
            try:
                photo_path = save_upload("photo")
                lat = float(latitude) if latitude else None
                lng = float(longitude) if longitude else None
                cursor = db.execute(
                    """INSERT INTO complaints
                       (user_id, title, category, description, location, latitude, longitude, photo_path)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)""",
                    (user_id, title, category, description, location, lat, lng, photo_path),
                )
                complaint_id = cursor.lastrowid
                db.execute(
                    "INSERT INTO complaint_updates (complaint_id, status, message) VALUES (?, ?, ?)",
                    (complaint_id, "submitted", "Your complaint has been submitted."),
                )
                db.commit()
                flash(f"Complaint submitted. Its reference number is #{complaint_id}.", "success")
                return redirect(url_for("complaints"))
            except (ValueError, OSError) as exc:
                error = str(exc)

    if request.method == "POST" and request.form.get("action") == "submit_review":
        complaint_id = int(request.form.get("complaint_id", 0))
        rating = int(request.form.get("rating", 0))
        comment = request.form.get("comment", "").strip() or None
        eligible = db.execute(
            "SELECT id FROM complaints WHERE id = ? AND user_id = ? AND status = 'resolved'",
            (complaint_id, user_id),
        ).fetchone()
        if not eligible or rating not in range(1, 6):
            flash("A review can be added only to a resolved complaint. Choose a rating from 1 to 5.", "error")
        else:
            try:
                db.execute(
                    "INSERT INTO reviews (complaint_id, user_id, rating, comment) VALUES (?, ?, ?, ?)",
                    (complaint_id, user_id, rating, comment),
                )
                db.commit()
                flash("Thank you for reviewing the completed work.", "success")
            except sqlite3.IntegrityError:
                flash("This complaint has already been reviewed.", "error")
        return redirect(url_for("complaints"))

    complaint_rows = db.execute(
        "SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC",
        (user_id,),
    ).fetchall()
    updates_by_complaint = {}
    for update in db.execute(
        """SELECT u.* FROM complaint_updates u
           JOIN complaints c ON c.id = u.complaint_id
           WHERE c.user_id = ? ORDER BY u.created_at ASC""",
        (user_id,),
    ).fetchall():
        updates_by_complaint.setdefault(update["complaint_id"], []).append(update)
    reviews_by_complaint = {}
    for review in db.execute(
        """SELECT r.* FROM reviews r
           JOIN complaints c ON c.id = r.complaint_id
           WHERE c.user_id = ?""",
        (user_id,),
    ).fetchall():
        reviews_by_complaint[review["complaint_id"]] = review

    return render_template(
        "complaints.html",
        categories=categories,
        complaints=complaint_rows,
        updates_by_complaint=updates_by_complaint,
        reviews_by_complaint=reviews_by_complaint,
        error=error,
    )


@app.route("/official", methods=["GET", "POST"])
@login_required("official")
def official():
    db = get_db()
    statuses = {
        "acknowledged": "Acknowledged",
        "in_progress": "In progress",
        "resolved": "Resolved",
        "rejected": "Rejected",
    }

    if request.method == "POST":
        complaint_id = int(request.form.get("complaint_id", 0))
        status = request.form.get("status", "")
        message = request.form.get("message", "").strip()
        if status not in statuses or not message:
            flash("Choose a status and add an update message.", "error")
        elif not db.execute("SELECT id FROM complaints WHERE id = ?", (complaint_id,)).fetchone():
            flash("That complaint could not be found.", "error")
        else:
            try:
                photo_path = save_upload("photo")
                db.execute("UPDATE complaints SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?", (status, complaint_id))
                db.execute(
                    """INSERT INTO complaint_updates
                       (complaint_id, official_id, status, message, photo_path)
                       VALUES (?, ?, ?, ?, ?)""",
                    (complaint_id, session["user"]["id"], status, message, photo_path),
                )
                db.commit()
                flash(f"Complaint #{complaint_id} has been updated.", "success")
            except (ValueError, OSError) as exc:
                flash(str(exc), "error")
        return redirect(url_for("official"))

    complaint_rows = db.execute(
        """SELECT c.*, u.full_name AS reporter_name, u.email AS reporter_email
           FROM complaints c JOIN users u ON u.id = c.user_id
           ORDER BY CASE c.status
               WHEN 'submitted' THEN 1 WHEN 'acknowledged' THEN 2
               WHEN 'in_progress' THEN 3 WHEN 'resolved' THEN 4
               ELSE 5 END, c.created_at DESC"""
    ).fetchall()
    updates_by_complaint = {}
    for update in db.execute("SELECT * FROM complaint_updates ORDER BY created_at ASC").fetchall():
        updates_by_complaint.setdefault(update["complaint_id"], []).append(update)

    return render_template(
        "official.html",
        complaints=complaint_rows,
        updates_by_complaint=updates_by_complaint,
        statuses=statuses,
    )


init_db()

if __name__ == "__main__":
    app.run(debug=True)
