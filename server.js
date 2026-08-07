const express = require('express');
const session = require('express-session');
const bcrypt = require('bcryptjs');
const multer = require('multer');
const path = require('path');
const fs = require('fs');
const mysql = require('mysql2/promise');

// ===== Configuration =====
// For production, change these or set environment variables.
const PORT = process.env.PORT || 8000;
const SESSION_SECRET = process.env.SESSION_SECRET || 'dev-water-technologies-secret-change-me';
const DB = {
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT || 3307),
  user: process.env.DB_USER || 'root',
  password: process.env.DB_PASSWORD || '',
  database: process.env.DB_NAME || 'dwt_site',
};

const ROOT = __dirname;
const UPLOAD_DIR = path.join(ROOT, 'uploads');
if (!fs.existsSync(UPLOAD_DIR)) fs.mkdirSync(UPLOAD_DIR, { recursive: true });

// ===== Database pool =====
const pool = mysql.createPool({ ...DB, waitForConnections: true, connectionLimit: 10 });

// ===== Session =====
const app = express();
app.use(session({
  secret: SESSION_SECRET,
  resave: false,
  saveUninitialized: false,
  cookie: { httpOnly: true, sameSite: 'lax', maxAge: 1000 * 60 * 60 * 8 },
}));
app.use(express.json());
app.use(express.urlencoded({ extended: true }));

// ===== Auth middleware =====
function isAdmin(req) { return !!req.session.admin; }
function requireAdmin(req, res, next) {
  if (!isAdmin(req)) {
    if (req.path.startsWith('/api/')) {
      return res.status(401).json({ ok: false, error: 'Not authenticated' });
    }
    return res.redirect('/admin.html');
  }
  next();
}

// ===== File upload =====
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const storage = multer.diskStorage({
  destination: UPLOAD_DIR,
  filename(req, file, cb) {
    const ext = path.extname(file.originalname).toLowerCase() || '.jpg';
    cb(null, 'proj_' + Date.now() + '_' + Math.round(Math.random() * 1e9) + ext);
  },
});
const upload = multer({
  storage,
  limits: { fileSize: 15 * 1024 * 1024 },
  fileFilter(req, file, cb) {
    if (ALLOWED_TYPES.includes(file.mimetype)) return cb(null, true);
    cb(new Error('Only JPG, PNG, WEBP or GIF images are allowed.'));
  },
});

// ===== Protected pages (must be before static serving) =====
app.get('/admin-dashboard.html', requireAdmin, (req, res) => {
  res.sendFile(path.join(ROOT, 'admin-dashboard.html'));
});
app.get('/admin-projects.html', requireAdmin, (req, res) => {
  res.sendFile(path.join(ROOT, 'admin-projects.html'));
});

// ===== Static site + uploads =====
app.use('/uploads', express.static(UPLOAD_DIR));
app.use(express.static(ROOT));

// ===== Auth routes =====
app.post('/api/login', async (req, res) => {
  try {
    const username = String(req.body.username || '').trim();
    const password = String(req.body.password || '');
    if (!username || !password) {
      return res.status(400).json({ ok: false, error: 'Enter username and password.' });
    }
    const [rows] = await pool.query('SELECT * FROM admin_users WHERE username = ? LIMIT 1', [username]);
    const user = rows[0];
    if (!user || !bcrypt.compareSync(password, user.password)) {
      if (req.get('X-Requested-With') === 'XMLHttpRequest') {
        return res.status(401).json({ ok: false, error: 'Invalid username or password.' });
      }
      return res.redirect('/admin.html?error=1');
    }
    req.session.admin = { id: user.id, username: user.username };
    if (req.get('X-Requested-With') === 'XMLHttpRequest') {
      return res.json({ ok: true });
    }
    return res.redirect('/admin-dashboard.html');
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.post('/api/logout', (req, res) => {
  req.session.destroy(() => {
    res.clearCookie('connect.sid');
    res.json({ ok: true });
  });
});

app.get('/api/me', (req, res) => {
  if (isAdmin(req)) return res.json({ ok: true, admin: req.session.admin });
  res.json({ ok: false, admin: null });
});

// ===== Projects (public read) =====
app.get('/api/projects', async (req, res) => {
  try {
    const q = String(req.query.q || '').trim();
    const cat = String(req.query.category || '').trim();
    let sql = 'SELECT * FROM projects WHERE published = 1';
    const params = [];
    if (q) { sql += ' AND (title LIKE ? OR description LIKE ?)'; params.push('%' + q + '%', '%' + q + '%'); }
    if (cat) { sql += ' AND category = ?'; params.push(cat); }
    sql += ' ORDER BY created_at DESC, id DESC';
    const [rows] = await pool.query(sql, params);
    res.json({ ok: true, projects: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Projects (admin read - includes drafts) =====
app.get('/api/admin/projects', requireAdmin, async (req, res) => {
  try {
    const q = String(req.query.q || '').trim();
    const cat = String(req.query.category || '').trim();
    let sql = 'SELECT * FROM projects WHERE 1=1';
    const params = [];
    if (q) { sql += ' AND (title LIKE ? OR description LIKE ?)'; params.push('%' + q + '%', '%' + q + '%'); }
    if (cat) { sql += ' AND category = ?'; params.push(cat); }
    sql += ' ORDER BY created_at DESC, id DESC';
    const [rows] = await pool.query(sql, params);
    res.json({ ok: true, projects: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.get('/api/projects/categories', async (req, res) => {
  try {
    const [rows] = await pool.query("SELECT DISTINCT category FROM projects WHERE category IS NOT NULL AND category <> '' ORDER BY category");
    res.json({ ok: true, categories: rows.map((r) => r.category) });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Projects (admin write) =====
app.post('/api/projects', requireAdmin, upload.array('images', 10), async (req, res) => {
  try {
    const title = String(req.body.title || '').trim();
    const description = String(req.body.description || '').trim();
    const category = String(req.body.category || '').trim();
    if (!req.files || !req.files.length) {
      return res.status(400).json({ ok: false, error: 'Choose at least one image.' });
    }
    if (!title) {
      return res.status(400).json({ ok: false, error: 'Enter a project title.' });
    }
    const inserted = [];
    for (const file of req.files) {
      const [result] = await pool.query(
        'INSERT INTO projects (title, description, category, image_path, published) VALUES (?, ?, ?, ?, 0)',
        [title, description, category, '/uploads/' + file.filename]
      );
      inserted.push(result.insertId);
    }
    const [rows] = await pool.query('SELECT * FROM projects ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: inserted.length + ' photo(s) uploaded (drafts). Publish them from the Projects Manager.', projects: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.put('/api/projects/:id', requireAdmin, upload.single('image'), async (req, res) => {
  try {
    const id = Number(req.params.id);
    const title = String(req.body.title || '').trim();
    const description = String(req.body.description || '').trim();
    const category = String(req.body.category || '').trim();
    if (!title) return res.status(400).json({ ok: false, error: 'Enter a project title.' });

    const [rows] = await pool.query('SELECT * FROM projects WHERE id = ?', [id]);
    const project = rows[0];
    if (!project) return res.status(404).json({ ok: false, error: 'Project not found.' });

    const published = req.body.published === undefined ? project.published : (req.body.published === '1' ? 1 : 0);

    if (req.file) {
      const oldPath = path.join(ROOT, project.image_path.replace(/^\//, ''));
      if (project.image_path.startsWith('/uploads/') && fs.existsSync(oldPath)) {
        fs.unlinkSync(oldPath);
      }
      await pool.query(
        'UPDATE projects SET title = ?, description = ?, category = ?, image_path = ?, published = ? WHERE id = ?',
        [title, description, category, '/uploads/' + req.file.filename, published, id]
      );
    } else {
      await pool.query(
        'UPDATE projects SET title = ?, description = ?, category = ?, published = ? WHERE id = ?',
        [title, description, category, published, id]
      );
    }

    const [all] = await pool.query('SELECT * FROM projects ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: 'Project updated.', projects: all });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.delete('/api/projects/:id', requireAdmin, async (req, res) => {
  try {
    const id = Number(req.params.id);
    const [rows] = await pool.query('SELECT * FROM projects WHERE id = ?', [id]);
    const project = rows[0];
    if (!project) return res.status(404).json({ ok: false, error: 'Project not found.' });

    const filePath = path.join(ROOT, project.image_path.replace(/^\//, ''));
    if (project.image_path.startsWith('/uploads/') && fs.existsSync(filePath)) {
      fs.unlinkSync(filePath);
    }
    await pool.query('DELETE FROM projects WHERE id = ?', [id]);

    const [all] = await pool.query('SELECT * FROM projects ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: 'Project deleted.', projects: all });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Testimonials (public read) =====
app.get('/api/testimonials', async (req, res) => {
  try {
    const [rows] = await pool.query(
      "SELECT id, name, company, message, rating FROM testimonials WHERE published = 1 ORDER BY created_at DESC, id DESC"
    );
    res.json({ ok: true, testimonials: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Testimonials (admin) =====
app.get('/api/admin/testimonials', requireAdmin, async (req, res) => {
  try {
    const [rows] = await pool.query('SELECT * FROM testimonials ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, testimonials: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.post('/api/testimonials', requireAdmin, async (req, res) => {
  try {
    const name = String(req.body.name || '').trim();
    const company = String(req.body.company || '').trim();
    const message = String(req.body.message || '').trim();
    const rating = Math.min(5, Math.max(1, Number(req.body.rating) || 5));
    if (!name || !message) return res.status(400).json({ ok: false, error: 'Enter a name and testimonial message.' });
    await pool.query(
      'INSERT INTO testimonials (name, company, message, rating, published) VALUES (?, ?, ?, ?, 0)',
      [name, company, message, rating]
    );
    const [rows] = await pool.query('SELECT * FROM testimonials ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: 'Testimonial added (draft). Publish it when ready.', testimonials: rows });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.put('/api/testimonials/:id', requireAdmin, async (req, res) => {
  try {
    const id = Number(req.params.id);
    const name = String(req.body.name || '').trim();
    const company = String(req.body.company || '').trim();
    const message = String(req.body.message || '').trim();
    const rating = Math.min(5, Math.max(1, Number(req.body.rating) || 5));
    const published = req.body.published === undefined ? undefined : (req.body.published === '1' ? 1 : 0);

    const [rows] = await pool.query('SELECT * FROM testimonials WHERE id = ?', [id]);
    const t = rows[0];
    if (!t) return res.status(404).json({ ok: false, error: 'Testimonial not found.' });

    if (published === undefined) {
      if (!name || !message) return res.status(400).json({ ok: false, error: 'Enter a name and testimonial message.' });
      await pool.query(
        'UPDATE testimonials SET name = ?, company = ?, message = ?, rating = ? WHERE id = ?',
        [name, company, message, rating, id]
      );
    } else {
      await pool.query('UPDATE testimonials SET published = ? WHERE id = ?', [published, id]);
    }
    const [all] = await pool.query('SELECT * FROM testimonials ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: 'Testimonial updated.', testimonials: all });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

app.delete('/api/testimonials/:id', requireAdmin, async (req, res) => {
  try {
    const id = Number(req.params.id);
    await pool.query('DELETE FROM testimonials WHERE id = ?', [id]);
    const [all] = await pool.query('SELECT * FROM testimonials ORDER BY created_at DESC, id DESC');
    res.json({ ok: true, message: 'Testimonial deleted.', testimonials: all });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Change password =====
app.post('/api/change-password', requireAdmin, async (req, res) => {
  try {
    const current = String(req.body.current || '');
    const next = String(req.body.next || '');
    if (!req.session.admin || !req.session.admin.id) {
      return res.status(401).json({ ok: false, error: 'Not authenticated.' });
    }
    const [rows] = await pool.query('SELECT * FROM admin_users WHERE id = ? LIMIT 1', [req.session.admin.id]);
    const user = rows[0];
    if (!user || !bcrypt.compareSync(current, user.password)) {
      return res.status(400).json({ ok: false, error: 'Current password is incorrect.' });
    }
    if (next.length < 6) {
      return res.status(400).json({ ok: false, error: 'New password must be at least 6 characters.' });
    }
    const hash = bcrypt.hashSync(next, 10);
    await pool.query('UPDATE admin_users SET password = ? WHERE id = ?', [hash, user.id]);
    res.json({ ok: true, message: 'Password changed successfully.' });
  } catch (err) {
    res.status(500).json({ ok: false, error: 'Server error.' });
  }
});

// ===== Start =====
app.listen(PORT, () => {
  console.log('DEV Water Technologies server running at http://localhost:' + PORT);
});
