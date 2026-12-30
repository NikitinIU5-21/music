import {RegistrationClient} from './registration-client.js';
const $=id=>document.getElementById(id);
const client=new RegistrationClient();
const names={home:'⌂ Главная',calendar:'◷ Календарь',teachers:'♙ Мои педагоги',requests:'♬ Заявки',profile:'⚙ Профиль'};
const el=(tag,text,cls)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;if(cls)e.className=cls;return e;};
const btn=(text,fn,cls)=>{const b=el('button',text,cls);b.type='button';b.onclick=fn;return b;};
const toast=text=>{$('message').textContent=text;$('message').hidden=!text;};
let busy=false, connections=[], lessons=[], requests=[], upcoming=[], monday='', today='', selectedTeacher='';
const run=async fn=>{if(busy)return;busy=true;try{toast('');await fn();}catch(e){toast(e.message||'Не удалось выполнить запрос');}finally{busy=false;}};
const addDays=(date,n)=>{const d=new Date(date+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+n);return d.toISOString().slice(0,10);};
const weekStart=date=>addDays(date,-((new Date(date+'T12:00:00Z').getUTCDay()+6)%7));
const fmt=(date,opts={day:'numeric',month:'long'})=>new Date(date+'T12:00:00Z').toLocaleDateString('ru-RU',{...opts,timeZone:'UTC'});
const currentMoscow=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Moscow',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const status=r=>({scheduled:'Подтверждено',pending:'Ожидает подтверждения',cancelled:'Отменено'})[r.status]||r.status;
function go(id){for(const key of Object.keys(names)){$(key).classList.toggle('active',key===id);$('nav-'+key).classList.toggle('active',key===id);}}
for(const [id,name] of Object.entries(names)){$('nav').append(btn(name,()=>go(id),'nav'));$('nav').lastElementChild.id='nav-'+id;}
function profile(p){$('sidebarName').textContent=p.displayName||'Ученик';$('fullName').value=p.displayName||'';document.querySelector('.avatar').textContent=(p.displayName||'♪').split(/\s+/).slice(0,2).map(s=>s[0]).join('').toUpperCase();}
let profileContacts=[],verificationChannel='',verificationChanging=false;
function contactRows(contacts){
    profileContacts=contacts;
    for(const [kind,channel] of [['Email','email'],['Phone','phone']]){
        const list=contacts.filter(c=>c.channel===channel);const c=list.find(c=>c.primary)||list[0];
        $('profile'+kind).value=c?.value||'';
        $('status'+kind).textContent=!c?'Не указан':c.verified?'Подтверждён':'Не подтверждён';
        $('status'+kind).className='tag '+(c?.verified?'green':'amber');
        $('verify'+kind).hidden=!c||c.verified;
        $('verify'+kind).disabled=channel==='email'?!client.emailLinkEnabled:!client.telegramEnabled;
        $('change'+kind).disabled=$('verify'+kind).disabled;
        $('change'+kind).textContent=c?'Изменить':'Добавить';
    }
}
function detail(r){$('detailInfo').textContent=r.teacherName+' · '+fmt(r.date)+' · '+r.time+' · '+r.duration+' мин · '+status(r);$('details').showModal();}
function line(r){const row=el('div',undefined,'row');const left=el('div');left.append(el('b',fmt(r.date)+' · '+r.time),el('br'),el('small',r.teacherName+' · '+r.duration+' мин'));row.append(left,el('span',status(r),'tag '+(r.status==='scheduled'?'green':'amber')),btn('Подробнее',()=>detail(r)));return row;}
function renderSchedule(){
    $('requestList').replaceChildren(...(requests.map(line)));if(!$('requestList').children.length)$('requestList').append(el('div','Нет ожидающих заявок','empty'));
    const next=upcoming[0];$('nearest').textContent=next?fmt(next.date):'—';$('nearestInfo').textContent=next?next.time+' · '+next.teacherName:'Нет занятий';
    $('upcoming').replaceChildren(...(upcoming.length?upcoming.map(line):[el('div','Нет предстоящих занятий','empty')]));
    $('period').textContent=fmt(monday)+' – '+fmt(addDays(monday,6));
    $('week').replaceChildren();
    for(let i=0;i<7;i++){const date=addDays(monday,i),cell=el('div',undefined,'day');cell.append(el('b',fmt(date,{weekday:'short',day:'numeric',month:'numeric'})));
        for(const r of lessons.filter(r=>r.date===date&&(!selectedTeacher||r.connectionId===selectedTeacher))){
            cell.append(btn(r.time+' · '+r.teacherName,()=>detail(r),'lesson '+(r.status==='cancelled'?'pending':'')));
        }$('week').append(cell);
    }
}
async function renderSlots(){
    const card=connections.find(c=>c.id===selectedTeacher&&c.status==='connected');
    if(!card)return;
    const {slots}=await client.booking('booking_slots',{studentId:card.id,from:monday});
    for(const slot of slots){
        const index=Array.from($('week').children).findIndex((_,i)=>addDays(monday,i)===slot.date);
        if(index<0)continue;
        $('week').children[index].append(btn(slot.time+' · Свободно',()=>run(async()=>{
            if(!confirm('Записаться на '+fmt(slot.date)+' в '+slot.time+'?'))return;
            await client.booking('booking_request',{studentId:card.id,...slot});
            await loadWeek(monday);toast('Заявка отправлена педагогу');
        }),'lesson'));
    }
}
async function loadWeek(date){const result=await client.studentLessons(date);monday=date;today=result.today;lessons=result.lessons;requests=result.requests;upcoming=result.upcoming;renderSchedule();await renderSlots();}
function connectionRows(){
    $('teacherCount').textContent=String(connections.filter(c=>c.status==='connected').length);
    const filter=$('teacherFilter');filter.replaceChildren(new Option('Все педагоги',''));
    const list=$('teacherList');list.replaceChildren();
    for(const c of connections){
        const row=el('div',undefined,'panel row'),left=el('div',undefined,'person');left.style.margin='0';left.style.display='flex';
        const avatar=el('div',c.teacherName.split(/\s+/).slice(0,2).map(s=>s[0]).join('').toUpperCase(),'avatar');
        const info=el('div');info.append(el('b',c.teacherName),el('br'),el('small',({connected:'Подключён',pending:'Приглашение',disabled:'Отключён'})[c.status]));
        left.append(avatar,info);row.append(left);
        if(c.status==='connected'){filter.append(new Option(c.teacherName,c.id));row.append(btn('Расписание',()=>{selectedTeacher=c.id;filter.value=c.id;go('calendar');run(()=>loadWeek(monday));},'primary'));}
        if(c.status==='pending'){row.append(btn('Подтвердить',()=>run(async()=>{if(!confirm('Подключить педагога '+c.teacherName+'?'))return;await client.studentConnection('student_invite_accept',{id:c.id,confirmed:true});await refresh();toast('Подключение подтверждено');}),'primary'));}
        list.append(row);
    }
    if(!connections.length)list.append(el('div','Нет подключённых педагогов','panel empty'));
    filter.value=selectedTeacher;if(filter.value!==selectedTeacher)selectedTeacher='';
}
async function refresh(){const result=await client.studentConnection('student_connections');connections=result.connections;$('accountId').value=result.accountId;connectionRows();await loadWeek(monday);}
function invitationCode(value){
    const raw=value.trim();if(/^[a-f0-9]{24}$/i.test(raw))return raw;
    let url;try{url=new URL(raw);}catch{throw new Error('Введите код или ссылку приглашения');}
    const match=url.hash.match(/^#invite=([a-f0-9]{24})$/i);
    if(url.origin!==location.origin||!match)throw new Error('Неверная ссылка приглашения');
    return match[1];
}
function openVerification(channel,changing=false){
    verificationChannel=channel;verificationChanging=changing;
    const label=channel==='email'?'почту':'телефон';
    $('verificationTitle').textContent=changing?(profileContacts.some(c=>c.channel===channel)?'Изменить ':'Добавить ')+label:'Подтвердить '+label;
    $('verificationNewLabel').hidden=!changing;
    $('verificationNewContact').required=changing;
    $('verificationNewContact').type=channel==='email'?'email':'tel';
    $('verificationNewContact').value='';
    $('verificationLogin').value=profileContacts.find(c=>c.verified&&c.primary)?.value||profileContacts.find(c=>c.verified)?.value||'';
    $('verificationPassword').value='';
    $('verificationForm').hidden=false;
    $('verificationMessage').textContent=changing?'Старый контакт останется действующим до подтверждения нового.':'';
    $('verificationTelegram').hidden=true;$('verificationTelegram').removeAttribute('href');
    $('verificationConfirm').hidden=channel!=='phone';
    $('contactVerification').showModal();
}
$('verifyEmail').onclick=()=>openVerification('email');
$('verifyPhone').onclick=()=>openVerification('phone');
$('changeEmail').onclick=()=>openVerification('email',true);
$('changePhone').onclick=()=>openVerification('phone',true);
$('verificationClose').onclick=()=>{$('verificationPassword').value='';$('contactVerification').close();};
$('contactVerification').addEventListener('close',()=>{$('verificationPassword').value='';});
$('verificationForm').onsubmit=async e=>{
    e.preventDefault();if(busy)return;busy=true;
    $('verificationMessage').textContent='';
    try{
        const result=await client.issueProfileContact(verificationChannel,$('verificationLogin').value,$('verificationPassword').value,verificationChanging?$('verificationNewContact').value:null);
        $('verificationForm').hidden=true;
        if(verificationChannel==='email'){
            $('verificationMessage').textContent='Письмо отправлено. Откройте ссылку в этом же браузере в течение 10 минут.';
        }else{
            const link=new URL(result.url);if(link.origin!=='https://t.me')throw new Error('Некорректная ссылка Telegram');
            $('verificationTelegram').href=link.href;$('verificationTelegram').hidden=false;
            $('verificationConfirm').hidden=false;
            $('verificationMessage').textContent='Откройте Telegram, нажмите Start, отправьте свой контакт и вернитесь сюда.';
        }
    }catch(e){$('verificationMessage').textContent=e.message;}finally{$('verificationPassword').value='';busy=false;}
};
$('verificationConfirm').onclick=async()=>{
    if(busy)return;busy=true;
    try{
        await client.confirmProfileContact('phone');
        contactRows(await client.studentProfileContacts());$('contactVerification').close();toast('Телефон подтверждён');
    }catch(e){$('verificationMessage').textContent=e.message;}finally{busy=false;}
};
$('profileForm').onsubmit=e=>{e.preventDefault();run(async()=>{profile(await client.updateProfile($('fullName').value));toast('Профиль сохранён');});};
$('inviteOpen').onclick=()=>$('invite').showModal();$('inviteClose').onclick=()=>$('invite').close();$('detailsClose').onclick=()=>$('details').close();
$('inviteForm').onsubmit=e=>{e.preventDefault();run(async()=>{const code=invitationCode($('inviteCode').value);const {invitation}=await client.studentConnection('student_invite_preview',{code});if(!confirm('Подключить педагога '+invitation.teacherName+'?'))return;await client.studentConnection('student_invite_accept',{code,confirmed:true});$('invite').close();$('inviteCode').value='';sessionStorage.removeItem('mvd-invite');await refresh();toast('Подключение подтверждено');});};
$('copyAccountId').onclick=()=>run(async()=>{await navigator.clipboard.writeText($('accountId').value);toast('ID скопирован');});
$('prevWeek').onclick=()=>run(()=>loadWeek(addDays(monday,-7)));$('nextWeek').onclick=()=>run(()=>loadWeek(addDays(monday,7)));$('todayWeek').onclick=()=>run(()=>loadWeek(weekStart(today)));
$('teacherFilter').onchange=()=>{selectedTeacher=$('teacherFilter').value;run(()=>loadWeek(monday));};
$('requestsOpen').onclick=()=>go('requests');$('teachersOpen').onclick=()=>go('teachers');

run(async()=>{
    await client.initialize();if(client.scope!=='authenticated'){location.replace('./');return;}
    const p=await client.getProfile();if(p.role!=='student'){location.replace('./');return;}
    profile(p);monday=weekStart(currentMoscow());await refresh();go('home');$('main').hidden=false;
    try{contactRows(await client.studentProfileContacts());}catch(e){$('contactHelp').textContent='Не удалось загрузить контактные данные';toast(e.message);}
    if(location.hash==='#profile-confirmed'){history.replaceState(null,'',location.pathname+location.search);go('profile');toast('Почта подтверждена');}
    const incoming=sessionStorage.getItem('mvd-invite');if(incoming&&/^[a-f0-9]{24}$/i.test(incoming)){$('inviteCode').value=incoming;go('teachers');$('invite').showModal();}
});
