// Mini-PayPal für Tests: Token, Order anlegen, Status, Freigabe (/test/approve/:id), Capture, Refund
const http = require('http'); const orders = {}; let n = 0; const log = [];
http.createServer((req, res) => { let b = ''; req.on('data', d => b += d); req.on('end', () => {
  const u = req.url, send = (c, o) => { res.writeHead(c, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };
  log.push(req.method + ' ' + u);
  if (u === '/test/log') return send(200, log);
  if (u === '/v1/oauth2/token') return (req.headers.authorization || '').includes(Buffer.from('CLIENT-ALT:').toString('base64').slice(0, 8)) ? send(200, { access_token: 'T' }) : send(401, { error_description: 'Client Authentication failed' });
  if (req.method === 'POST' && u === '/v2/checkout/orders') { const id = 'ORD' + (++n); const j = JSON.parse(b); orders[id] = { id, status: 'CREATED', amount: j.purchase_units[0].amount.value, ref: j.purchase_units[0].invoice_id }; return send(201, { id, status: 'CREATED' }); }
  let m;
  if ((m = u.match(/^\/test\/approve\/(\w+)/))) { orders[m[1]].status = 'APPROVED'; return send(200, {}); }
  if ((m = u.match(/^\/v2\/checkout\/orders\/(\w+)\/capture/))) { const o = orders[m[1]]; if (!o) return send(404, {}); if (o.status === 'COMPLETED') return send(422, { details: [{ issue: 'ORDER_ALREADY_CAPTURED' }] }); if (o.status !== 'APPROVED') return send(422, { details: [{ issue: 'ORDER_NOT_APPROVED' }] });
    o.status = 'COMPLETED'; return send(201, { status: 'COMPLETED', purchase_units: [{ payments: { captures: [{ id: 'CAP-' + o.id, status: 'COMPLETED', amount: { value: o.amount } }] } }] }); }
  if ((m = u.match(/^\/v2\/checkout\/orders\/(\w+)$/))) { const o = orders[m[1]]; return o ? send(200, { status: o.status, purchase_units: [{ payments: o.status === 'COMPLETED' ? { captures: [{ id: 'CAP-' + o.id, status: 'COMPLETED', amount: { value: o.amount } }] } : {} }] }) : send(404, {}); }
  if ((m = u.match(/^\/v2\/payments\/captures\/([\w-]+)\/refund/))) return send(201, { id: 'REF' + (++n), status: 'COMPLETED' });
  send(404, { name: 'NOT_FOUND' });
}); }).listen(8099, () => console.log('pp-mock bereit'));
