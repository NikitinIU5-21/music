import {createHash,timingSafeEqual} from 'node:crypto';
const hex=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const uuid=v=>typeof v==='string'&&/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/.test(v);
const equal=(a,b)=>hex(a)&&hex(b)&&timingSafeEqual(Buffer.from(a,'hex'),Buffer.from(b,'hex'));
// finalize must use the supplied transaction for verified ownership assignment.
// No public endpoint until a real finalizer and concurrency tests exist.
export function createClaimStore({pool,applicationId,proof,finalize}) {
 if(typeof pool?.connect!=='function'||typeof applicationId!=='string'||!applicationId||typeof proof?.matches!=='function'||typeof finalize!=='function')throw new TypeError('Invalid configuration');
 return {async confirm({claimId,credential,code}={}){
  if(!uuid(claimId)||!hex(credential))return {verified:false};
  const client=await pool.connect();
  try{
   await client.query('BEGIN');
   const {rows:[row]}=await client.query('SELECT *, expires_at > clock_timestamp() AS valid FROM mvd_registration_claims WHERE application_id=$1 AND claim_id=$2 FOR UPDATE',[applicationId,claimId]);
   const credentialDigest=createHash('sha256').update(credential).digest('hex');
   if(!row||!equal(credentialDigest,row.credential_digest)||!row.valid||row.consumed_at||row.attempts_remaining<=0){await client.query('ROLLBACK');return {verified:false};}
   if(!proof.matches(claimId,code,row.code_digest)){
    await client.query('UPDATE mvd_registration_claims SET attempts_remaining=attempts_remaining-1 WHERE application_id=$1 AND claim_id=$2',[applicationId,claimId]);
    await client.query('COMMIT');return {verified:false};
   }
   if(await finalize(client,row)!==true){await client.query('ROLLBACK');return {verified:false};}
   const consumed=await client.query('UPDATE mvd_registration_claims SET consumed_at=clock_timestamp() WHERE application_id=$1 AND claim_id=$2 AND expires_at>clock_timestamp() AND consumed_at IS NULL',[applicationId,claimId]);
   if(consumed.rowCount!==1){await client.query('ROLLBACK');return {verified:false};}
   await client.query('COMMIT');return {verified:true};
  }catch(error){await client.query('ROLLBACK');throw error;}finally{client.release();}
 }};
}
