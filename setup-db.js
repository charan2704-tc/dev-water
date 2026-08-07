const mysql = require('mysql2/promise');
const bcrypt = require('bcryptjs');
const fs = require('fs');

const DB = {
  host: '127.0.0.1',
  port: 3307,
  user: 'root',
  password: '',
};

const DB_NAME = 'dwt_site';
const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD = 'admin123';

async function main() {
  const conn = await mysql.createConnection(DB);
  await conn.query(`CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4`);
  await conn.query(`USE \`${DB_NAME}\``);

  await conn.query(`CREATE TABLE IF NOT EXISTS admin_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);

  await conn.query(`CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    category VARCHAR(100),
    image_path VARCHAR(300) NOT NULL,
    published TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);

  await conn.query(`CREATE TABLE IF NOT EXISTS testimonials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    company VARCHAR(150),
    message TEXT NOT NULL,
    rating TINYINT NOT NULL DEFAULT 5,
    published TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`);

  const [colRows] = await conn.query(
    "SELECT COUNT(*) AS c FROM information_schema.columns WHERE table_schema = ? AND table_name = 'projects' AND column_name = 'published'",
    [DB_NAME]
  );
  if (Number(colRows[0].c) === 0) {
    await conn.query('ALTER TABLE projects ADD COLUMN published TINYINT(1) NOT NULL DEFAULT 1 AFTER image_path');
    console.log('Added published column (existing photos stay published).');
  }

  const [rows] = await conn.query('SELECT id FROM admin_users WHERE username = ?', [ADMIN_USERNAME]);
  if (!rows.length) {
    const hash = bcrypt.hashSync(ADMIN_PASSWORD, 10);
    await conn.query('INSERT INTO admin_users (username, password) VALUES (?, ?)', [ADMIN_USERNAME, hash]);
    console.log('Admin created -> username: ' + ADMIN_USERNAME + '  password: ' + ADMIN_PASSWORD);
  } else {
    console.log('Admin already exists.');
  }

  const [projRows] = await conn.query('SELECT COUNT(*) AS c FROM projects');
  if (Number(projRows[0].c) === 0) {
    let seeded = 0;
    for (let n = 1; n <= 20; n++) {
      const f = 'images/' + n + '.jpeg';
      const full = 'C:/Users/chara/OneDrive/Documents/Default Project/' + f;
      if (fs.existsSync(full)) {
        await conn.query(
          'INSERT INTO projects (title, description, category, image_path) VALUES (?, ?, ?, ?)',
          ['Project Photo ' + n, '', '', '/images/' + n + '.jpeg']
        );
        seeded++;
      }
    }
    console.log('Seeded ' + seeded + ' existing photos into the gallery.');
  } else {
    console.log('Projects table already has entries; skipping seed.');
  }

  const [testRows] = await conn.query('SELECT COUNT(*) AS c FROM testimonials');
  if (Number(testRows[0].c) === 0) {
    const samples = [
      ['S. Kumar', 'Operations Manager, Textile Unit', 'Very professional team. Our 380 KLD ETP has been running trouble-free for two years with excellent support.', 5],
      ['R. Venkatesh', 'Factory Owner, Food Processing', 'The DWTP they installed delivers perfectly consistent water quality. Genuine equipment and fair pricing.', 5],
      ['A. Jayaprakash', 'Plant Head, Pharmaceutical', 'Quick installation and great after-sales service. Highly recommended for RO systems.', 4]
    ];
    for (const t of samples) {
      await conn.query(
        'INSERT INTO testimonials (name, company, message, rating, published) VALUES (?, ?, ?, ?, 0)',
        t
      );
    }
    console.log('Seeded 3 sample testimonials (drafts). Publish them from the dashboard when ready.');
  } else {
    console.log('Testimonials table already has entries; skipping seed.');
  }

  await conn.end();
  console.log('Database ready: ' + DB_NAME);
}

main().catch((err) => {
  console.error('Setup failed:', err.message);
  process.exit(1);
});
