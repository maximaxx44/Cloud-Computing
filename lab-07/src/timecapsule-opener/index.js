'use strict';

const { Client } = require('pg');

exports.handler = async () => {
  const db = new Client({ ssl: { ca: require('node:fs').readFileSync(require('node:path').join(__dirname, 'rds-ca.pem'), 'utf8') }, connectionTimeoutMillis: 4000, statement_timeout: 8000 });
  try {
    await db.connect();
    const result = await db.query(
      `WITH due AS (
         SELECT id FROM capsules
          WHERE opened_at IS NULL AND open_at <= (CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
          ORDER BY open_at, id
          LIMIT 100 FOR UPDATE SKIP LOCKED
       ), opened AS (
         UPDATE capsules c SET opened_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC'
           FROM due WHERE c.id = due.id
         RETURNING c.id, c.user_id, c.title, c.recipient_email
       ), notified AS (
         INSERT INTO notifications (capsule_id, user_id, recipient, message, event_key)
         SELECT c.id, c.user_id, COALESCE(c.recipient_email, u.email),
                format('Capsule "%s" is now open.', c.title), 'capsule.opened:' || c.id
           FROM opened c JOIN users u ON u.id = c.user_id
         ON CONFLICT (event_key) DO NOTHING
       )
       SELECT id FROM opened ORDER BY id`
    );
    console.log('opened=%d', result.rowCount);
    return { type: 'capsule.opened', opened: result.rowCount, capsule_ids: result.rows.map(row => row.id) };
  } finally {
    await db.end().catch(() => {});
  }
};
