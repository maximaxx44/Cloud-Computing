'use strict';

const { Client } = require('pg');
const { setTimeout: sleep } = require('node:timers/promises');

exports.handler = async ({ Records }) => {
  const failures = [];
  for (const record of Records) {
    let db;
    try {
      const event = JSON.parse(record.body);
      if (event.type !== 'capsule.sealed' || !Number.isSafeInteger(event.capsule_id) ||
          event.capsule_id <= 0 || event.event_id !== 'capsule.sealed:' + event.capsule_id) {
        throw new Error('Invalid capsule.sealed event');
      }
      await sleep(Number(process.env.MAIL_DELAY_SECONDS ?? 3) * 1000);
      db = new Client({ ssl: { ca: require('node:fs').readFileSync(require('node:path').join(__dirname, 'rds-ca.pem'), 'utf8') }, connectionTimeoutMillis: 4000, statement_timeout: 5000 });
      await db.connect();
      const result = await db.query(
        `INSERT INTO notifications (capsule_id, user_id, recipient, message, event_key)
         SELECT c.id, c.user_id, COALESCE(c.recipient_email, u.email),
                format('Capsule "%s" was sealed for you until %s UTC.',
                       c.title, to_char(c.open_at, 'YYYY-MM-DD HH24:MI:SS')),
                $2
           FROM capsules c JOIN users u ON u.id = c.user_id
          WHERE c.id = $1
         ON CONFLICT (event_key) DO NOTHING`,
        [event.capsule_id, event.event_id]
      );
      console.log('message=%s capsule=%d inserted=%d receive=%s',
        record.messageId, event.capsule_id, result.rowCount, record.attributes.ApproximateReceiveCount);
    } catch (error) {
      console.error('message=%s failed code=%s receive=%s',
        record.messageId, error.code ?? error.name, record.attributes.ApproximateReceiveCount);
      failures.push({ itemIdentifier: record.messageId });
    } finally {
      if (db) await db.end().catch(() => {});
    }
  }
  return { batchItemFailures: failures };
};
