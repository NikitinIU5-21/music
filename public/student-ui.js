import {RegistrationClient} from './registration-client.js';
const $=id=>document.getElementById(id);
const client=new RegistrationClient();
const status=t=>{$('message').textContent=t;};
const run=async fn=>{try{await fn();}catch(e){status(e.message||'Не удалось выполнить запрос');}};
const names={home:'⌂ Главная',calendar:'◷ Календарь',teachers:'♙ Мои педагоги',requests:'♬ Заявки',profile:'⚙ Профиль'};
function go(id){for(const key of Object.keys(names)){$(key).hidden=key!==id;$('nav-'+key).classList.toggle('active',key===id);}}
for(const [id,name] of Object.entries(names)){const b=document.createElement('button');b.className='nav';b.id='nav-'+id;b.textContent=name;b.onclick=()=>go(id);$('nav').append(b);}
function profile(p){$('sidebarName').textContent=p.displayName||'Ученик';$('fullName').value=p.displayName||'';}
async function connections(){const result=await client.studentConnection('student_connections');const list=$('teacherList');list.replaceChildren();$('teacherCount').textContent=String(result.connections.filter(c=>c.status==='connected').length);for(const c of result.connections){const row=document.createElement('div');row.className='panel row';const name=document.createElement('span');name.textContent=c.teacherName+' · '+({connected:'Подключён',pending:'Приглашение',disabled:'Отключён'}[c.status]||'');row.append(name);if(c.status==='pending'){const b=document.createElement('button');b.textContent='Подтвердить';b.onclick=()=>run(async()=>{if(!confirm('Подключить педагога '+c.teacherName+'?'))return;await client.studentConnection('student_invite_accept',{id:c.id,confirmed:true});await connections();});row.append(b);}list.append(row);}if(!result.connections.length)list.textContent='Нет подключённых педагогов';}
$('profileForm').onsubmit=e=>{e.preventDefault();run(async()=>{profile(await client.updateProfile($('fullName').value));status('Профиль сохранён');});};
$('inviteOpen').onclick=()=>$('invite').showModal();$('inviteClose').onclick=()=>$('invite').close();
$('inviteForm').onsubmit=e=>{e.preventDefault();run(async()=>{const code=$('inviteCode').value.trim();const {invitation}=await client.studentConnection('student_invite_preview',{code});if(!confirm('Подключить педагога '+invitation.teacherName+'?'))return;await client.studentConnection('student_invite_accept',{code,confirmed:true});$('invite').close();$('inviteCode').value='';await connections();status('Подключение подтверждено');});};
run(async()=>{await client.initialize();if(client.scope!=='authenticated'){location.replace('./');return;}const p=await client.getProfile();if(p.role!=='student'){location.replace('./');return;}profile(p);await connections();go('home');$('main').hidden=false;status('');});
