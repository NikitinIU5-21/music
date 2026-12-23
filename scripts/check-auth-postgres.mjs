import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
import {readFile} from 'node:fs/promises';
const root=resolve('.platform');
const require=createRequire(resolve(root,'package.json'));
const load=async name=>import(pathToFileURL(require.resolve(name)).href);
const pg=require('pg');
const pool=new pg.Pool({connectionString:'postgresql://mvd_test:mvd_test@127.0.0.1:5432/mvd_test'});
try {
 for(const file of ['001_sessions.sql','002_accounts_profiles.sql']) await pool.query(await readFile(resolve(root,'database/postgresql',file),'utf8'));
 const {createPostgresAccountStore}=await load('@nikitiniu5-21/auth-core/postgres-account-store');
 const {createAccountRegistration}=await load('@nikitiniu5-21/auth-core/accounts');
 const {createPasswordLogin}=await load('@nikitiniu5-21/auth-core/password-login');
 const store=createPostgresAccountStore(pool);
 const applicationId='mvd-ci';
 const service=createAccountRegistration({store,applicationId,policy:{mode:'open',allowAdminCreation:false},minPasswordLength:8});
 const register=password=>service.register({login:'synthetic',password},{channel:'self'});
 await assert.rejects(register('1234567'),TypeError);
 const result=await register('12345678');
 assert.equal(result.created,true);
 assert.equal((await store.findByLogin(applicationId,'synthetic')).status,'pending');
 assert.equal((await register('12345678')).created,false);
 assert.equal(await store.findByLogin('other-app','synthetic'),null);
 const login=createPasswordLogin({store,applicationId,ttlSeconds:3600});
 assert.equal((await login.login({login:'synthetic',password:'12345678'})).authenticated,false);
 console.log('Disposable PostgreSQL registration checks passed');
} finally {await pool.end();}
