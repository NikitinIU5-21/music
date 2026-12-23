// Input validation only; this does not prove ownership or reserve a contact.
export function normalizeRegistrationContact(channel,value) {
  if(typeof value!=='string'||Buffer.byteLength(value)>256||/[\x00-\x1f\x7f]/.test(value)) throw new TypeError('Invalid contact');
  const v=value.trim();
  if(channel==='email'&&v.length<=254&&/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return {channel,value:v.toLowerCase()};
  if(channel==='phone'){
    const compact=v.replace(/[ ()-]/g,'');
    if(/^\+[1-9]\d{7,14}$/.test(compact)) return {channel,value:compact};
  }
  throw new TypeError('Invalid contact');
}
