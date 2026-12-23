import {createHmac,randomInt,randomBytes,timingSafeEqual} from 'node:crypto';
export function createClaimCode({key,applicationId}) {
 if(!Buffer.isBuffer(key)||key.length!==32||typeof applicationId!=='string'||!applicationId||applicationId.includes('\0')) throw new TypeError('Invalid configuration');
 const secret=Buffer.from(key);
 const digest=(claimId,code)=>{
  if(typeof claimId!=='string'||!/^[0-9a-f-]{36}$/.test(claimId)||typeof code!=='string'||!/^\d{6}$/.test(code)) throw new TypeError('Invalid proof');
  return createHmac('sha256',secret).update(JSON.stringify(['mvd-registration-v1',applicationId,claimId,code])).digest('hex');
 };
 return {
  issue(claimId){const code=String(randomInt(1000000)).padStart(6,'0');return {code,codeDigest:digest(claimId,code),credential:randomBytes(32).toString('hex'),ttlSeconds:600,attempts:5};},
  digest,
  matches(claimId,code,expected){if(typeof expected!=='string'||!/^[a-f0-9]{64}$/.test(expected))return false;try{return timingSafeEqual(Buffer.from(digest(claimId,code),'hex'),Buffer.from(expected,'hex'));}catch{return false;}}
 };
}
