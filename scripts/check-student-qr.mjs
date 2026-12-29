import fs from 'node:fs';
import vm from 'node:vm';
import crypto from 'node:crypto';
import assert from 'node:assert/strict';
const html=fs.readFileSync(new URL('../public/students.html',import.meta.url),'utf8');
const code=html.slice(html.indexOf('function invitationMatrix('),html.indexOf('function drawInvitationQr('));
const ctx=vm.createContext({TextEncoder});vm.runInContext(code,ctx);
const matrix=ctx.invitationMatrix("https://myvocaldiary.ru/#invite=0123456789abcdef01234567");
// Independent reference: Kazuhiko Arase QR encoder, version 4-L, mask 0.
assert.equal(crypto.createHash('sha256').update(matrix.map(row=>row.join('')).join('')).digest('hex'),'c785db0e572e963dbd9c655c1f3089715fd6596c51c97bf17db8dda5eea48659');
assert.throws(()=>ctx.invitationMatrix('a'.repeat(79)));
console.log('STUDENT_QR_TEST_OK');
