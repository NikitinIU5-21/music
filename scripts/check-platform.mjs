import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
import {randomBytes} from 'node:crypto';
const root=resolve(process.argv[2] ?? '.platform');
const require=createRequire(resolve(root,'package.json'));
const load=async name=>import(pathToFileURL(require.resolve(name)).href);
const auth=await load('@nikitiniu5-21/auth-core');
const security=await load('@nikitiniu5-21/security-core');
const password='synthetic-smoke-password';
const hash=await auth.hashPassword(password);
assert.equal(await auth.verifyPassword(password,hash),true);
assert.equal(await auth.verifyPassword('wrong',hash),false);
const {token,digest}=auth.createSessionToken();
assert.equal(auth.sessionTokenDigest(token),digest);
assert.notEqual(token,digest);
const options={key:randomBytes(32),keyId:'smoke',context:{applicationId:'myvocaldiary-test',ownerId:'synthetic',objectId:'test'}};
const payload=Buffer.from('synthetic');
const envelope=security.encryptBytes(payload,options);
assert.deepEqual(security.decryptBytes(envelope,options),payload);
assert.throws(()=>security.decryptBytes(envelope,{...options,context:{...options.context,applicationId:'other'}}));
for(const [name,fn] of [['accounts','createAccountRegistration'],['password-login','createPasswordLogin'],['postgres-account-store','createPostgresAccountStore'],['contact-verification','createContactVerification']]){
 const mod=await load('@nikitiniu5-21/auth-core/'+name);
 assert.equal(typeof mod[fn],'function');
}
console.log('Platform import and primitive smoke checks passed');

const {createAccountRegistration}=await load('@nikitiniu5-21/auth-core/accounts');
const registration=createAccountRegistration({applicationId:'myvocaldiary-test',policy:{mode:'open',allowAdminCreation:false},minPasswordLength:8,store:{create:async()=>true}});
const register=password=>registration.register({login:'synthetic',password},{channel:'self'});
await assert.rejects(register('1234567'),TypeError);
assert.equal((await register('12345678')).created,true);
