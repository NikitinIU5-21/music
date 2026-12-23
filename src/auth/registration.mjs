import {randomUUID} from 'node:crypto';

// Internal account creation only. Contact ownership, role persistence and
// session issuance must be implemented before exposing a public endpoint.
export function createRegistrationBoundary({registration}) {
  if(typeof registration?.register!=='function') throw new TypeError('Registration service required');
  return async function register(input) {
    if(!input || typeof input!=='object') throw new TypeError('Invalid input');
    const {displayName,password,role}=input;
    if(!['teacher','student','both'].includes(role)) throw new TypeError('Invalid role');
    if(typeof displayName!=='string'||!displayName.trim()||Buffer.byteLength(displayName)>160||/[\x00-\x1f\x7f]/.test(displayName)) throw new TypeError('Invalid display name');
    if(typeof password!=='string'||[...password].length<8||Buffer.byteLength(password)>1024||Buffer.from(password).toString('utf8')!==password) throw new TypeError('Invalid password');
    const result=await registration.register({login:randomUUID(),displayName:displayName.trim(),password},{channel:'self'});
    if(!result.created) return {created:false};
    return {created:true,subjectId:result.account.subjectId,status:result.account.status,requestedRole:role};
  };
}
