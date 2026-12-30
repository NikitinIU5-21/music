import {RegistrationClient} from './registration-client.js';
const $=id=>document.getElementById(id);
const client=new RegistrationClient();
if(document.documentElement.dataset.liveRegistration==='true'){
    let busy=false;
    let pendingContact='';
    let emailProof=null;
    let initialized=false;
    const status=message=>{$('status').textContent=message;};
    const run=async task=>{
        if(busy)return;
        busy=true;
        const buttons=[...document.querySelectorAll('button')].filter(b=>!b.disabled);
        buttons.forEach(b=>b.disabled=true);
        try{await task();}catch(e){status(e.message||'Операция недоступна');}
        finally{busy=false;buttons.forEach(b=>b.disabled=false);}
    };
    const profileForms=new Map();
    for(const id of ['profile']){
        const form=document.createElement('form');
        const label=document.createElement('label');
        label.textContent='Имя';
        const name=document.createElement('input');
        name.required=true;name.maxLength=160;name.autocomplete='name';
        label.append(name);
        const role=document.createElement('p');
        const save=document.createElement('button');
        save.type='submit';save.textContent='Сохранить имя';
        form.append(label,role,save);
        form.hidden=true;
        $(id).append(form);
        profileForms.set(id,{form,name,role});
        form.addEventListener('submit',e=>{
            e.preventDefault();
            run(async()=>{
                const data=await client.updateProfile(name.value);
                name.value=data.displayName;
                status('Имя сохранено.');
            });
        });
    }
    const histories=[];
    for(const id of ['profile']){
        const section=document.createElement('section');
        const heading=document.createElement('h3');heading.textContent='История согласий';
        const list=document.createElement('ul');
        const open=document.createElement('button');open.type='button';open.textContent='Показать историю';
        const more=document.createElement('button');more.type='button';more.textContent='Загрузить ещё';more.hidden=true;
        let cursor=0;
        const clear=()=>{cursor=0;list.replaceChildren();more.hidden=true;};
        const load=async()=>{
            const events=await client.consentHistory(cursor);
            for(const event of events){
                const item=document.createElement('li');
                const link=document.createElement('a');
                link.href='./legal.php?'+new URLSearchParams({type:event.document_type,version:event.document_version});
                link.target='_blank';link.rel='noopener noreferrer';
                link.textContent=({terms:'Пользовательское соглашение',personal_data_consent:'Согласие на обработку ПД'}[event.document_type]||event.document_type)+' — '+event.document_version;
                item.append(link,' · '+(event.event_type==='accepted'?'Принято':'Отозвано')+' · '+new Date(Number(event.occurred_at)*1000).toLocaleString('ru-RU'));
                list.append(item);cursor=Number(event.event_id);
            }
            if(!list.childNodes.length){const item=document.createElement('li');item.textContent='Нет записей';list.append(item);}
            more.hidden=events.length<100;
        };
        open.onclick=()=>run(async()=>{clear();await load();});
        more.onclick=()=>run(load);
        section.append(heading,open,list,more);$(id).append(section);
        histories.push(clear);
    }
    const exportButton=document.createElement('button');
    exportButton.type='button';exportButton.textContent='Скачать мои персональные данные';
    exportButton.onclick=()=>run(async()=>{
        const data=await client.exportPersonalData();
        const url=URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));
        const link=document.createElement('a');
        link.href=url;link.download='myvocaldiary-personal-data.json';
        document.body.append(link);link.click();link.remove();
        setTimeout(()=>URL.revokeObjectURL(url),1000);
        status('Файл персональных данных подготовлен.');
    });
    $('profile').append(exportButton);
    const deletionButtons=[];
    for(const id of ['profile']){
        const button=document.createElement('button');
        button.type='button';button.textContent='Удалить аккаунт';button.hidden=true;
        button.onclick=()=>{
            if(!window.confirm('Подать заявку на удаление аккаунта? Доступ будет заблокирован сразу. Данные будут удалены после необходимых проверок.'))return;
            run(async()=>{
                const result=await client.requestAccountDeletion();clearIncoming();connectionPanel.hidden=true;
                histories.forEach(clear=>clear());pendingContact='';
                for(const fields of profileForms.values()){fields.name.value='';fields.role.textContent='';fields.form.hidden=true;}
                show('home');
                initialized=false;
                try{await refreshRegistration();}catch(e){status('Заявка принята. Номер: '+result.requestId+'. Для нового входа обновите страницу.');return;}
                status('Заявка на удаление принята. Номер: '+result.requestId);
            });
        };
        $(id).append(button);deletionButtons.push(button);
    }
    const notificationForm=document.createElement('form');
    const heading=document.createElement('h3');heading.textContent='Telegram-уведомления';
    const notificationState=document.createElement('p');notificationState.textContent='Проверить подключение';
    const contact=document.createElement('input');contact.placeholder='Подтверждённая почта или телефон';contact.autocomplete='username';
    const password=document.createElement('input');password.type='password';password.placeholder='Текущий пароль';password.autocomplete='current-password';
    const code=document.createElement('input');code.placeholder='Код из Telegram';code.inputMode='numeric';code.maxLength=6;code.hidden=true;
    const link=document.createElement('a');link.textContent='Открыть Telegram';link.target='_blank';link.rel='noopener noreferrer';link.hidden=true;
    const makeButton=(label,fn)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=()=>run(fn);return b;};
    const clearLink=()=>{link.hidden=true;link.removeAttribute('href');code.hidden=true;code.value='';};
    const credentials=()=>{const fields={contact:contact.value.trim(),password:password.value};password.value='';return fields;};
    const refreshLink=async()=>{const result=await client.notificationLink('notification_link_status');notificationState.textContent=result.linked?'Telegram подключён':'Telegram не подключён';};
    const check=makeButton('Проверить статус',refreshLink);
    const begin=makeButton('Подключить Telegram',async()=>{
        clearLink();
        const result=await client.notificationLink('begin_notification_link',credentials());
        const url=new URL(result.url);if(url.origin!=='https://t.me')throw new Error('Некорректная ссылка Telegram');
        link.href=url.href;link.hidden=false;code.hidden=false;
        status('Откройте Telegram, получите код и повторно введите пароль для подтверждения.');
    });
    const confirm=makeButton('Подтвердить подключение',async()=>{
        if(!/^[0-9]{6}$/.test(code.value))throw new Error('Введите шестизначный код.');
        await client.notificationLink('confirm_notification_link',{...credentials(),code:code.value,confirmed:true});
        clearLink();await refreshLink();
    });
    const unlink=makeButton('Отключить Telegram',async()=>{
        if(!window.confirm('Отключить Telegram-уведомления?'))return;
        await client.notificationLink('unlink_notification',{...credentials(),confirmed:true});
        clearLink();await refreshLink();
    });
    notificationForm.addEventListener('submit',e=>e.preventDefault());
    notificationForm.append(heading,notificationState,check,contact,password,begin,link,code,confirm,unlink);
    $('profile').append(notificationForm);
    const studentCabinetLink=document.createElement('a');
    studentCabinetLink.href='./?view=student';studentCabinetLink.textContent='Кабинет ученика';studentCabinetLink.hidden=true;
    $('profile').append(studentCabinetLink);
    const studentsLink=document.createElement('a');
    studentsLink.href='./?view=students';studentsLink.textContent='Ученики';studentsLink.hidden=true;
    $('profile').append(studentsLink);
    const calendarLink=document.createElement('a');
    calendarLink.href='./?view=calendar';calendarLink.textContent='Календарь';calendarLink.hidden=true;
    $('profile').append(calendarLink);
    // Keep an invite through login/registration in this tab, never send it in URL query strings.
    const inviteMatch=location.hash.match(/^#invite=([a-f0-9]{24})$/i);
    let incomingInvite=inviteMatch?.[1]||sessionStorage.getItem('mvd-invite')||'';
    if(inviteMatch){sessionStorage.setItem('mvd-invite',incomingInvite);history.replaceState(null,'',location.pathname+location.search);}
    const connectionPanel=document.createElement('div');connectionPanel.hidden=true;
    const connectionTitle=document.createElement('h3');connectionTitle.textContent='Подключение к педагогу';
    const accountLabel=document.createElement('label');accountLabel.textContent='Мой ID аккаунта';
    const accountId=document.createElement('input');accountId.readOnly=true;accountLabel.append(accountId);
    const copyId=makeButton('Копировать ID',async()=>{if(navigator.clipboard)await navigator.clipboard.writeText(accountId.value);else{accountId.select();return;}status('ID скопирован.');});
    const inviteLabel=document.createElement('label');inviteLabel.textContent='Код приглашения';
    const inviteInput=document.createElement('input');inviteInput.maxLength=24;inviteInput.autocomplete='off';inviteLabel.append(inviteInput);
    const invitePreview=document.createElement('div');const connectionList=document.createElement('div');
    let previewCode=null;
    const clearIncoming=()=>{incomingInvite='';previewCode=null;inviteInput.value='';sessionStorage.removeItem('mvd-invite');invitePreview.replaceChildren();};
    const showPreview=async()=>{
        invitePreview.replaceChildren();previewCode=null;
        const code=inviteInput.value.trim();if(!/^[a-f0-9]{24}$/i.test(code))throw new Error('Введите код из 24 символов.');
        const {invitation}=await client.studentConnection('student_invite_preview',{code});previewCode=code;
        const message=document.createElement('p');message.textContent='Педагог: '+invitation.teacherName+'. Карточка: '+invitation.cardName+'.';
        const accept=makeButton('Подтвердить подключение',async()=>{
            if(previewCode!==code||inviteInput.value.trim()!==code)throw new Error('Проверьте приглашение заново.');
            await client.studentConnection('student_invite_accept',{code,confirmed:true});clearIncoming();await refreshConnections();status('Подключение подтверждено.');
        });
        invitePreview.append(message,accept);
    };
    const checkInvite=makeButton('Проверить приглашение',showPreview);
    inviteInput.addEventListener('input',()=>{previewCode=null;invitePreview.replaceChildren();});
    const refreshConnections=async()=>{
        const result=await client.studentConnection('student_connections');
        accountId.value=result.accountId;connectionList.replaceChildren();
        for(const connection of result.connections){
            const item=document.createElement('div');const p=document.createElement('p');
            p.textContent=connection.teacherName+' — '+connection.cardName+' · '+({pending:'Ожидает подтверждения',connected:'Подключено',disabled:'Сотрудничество прекращено'}[connection.status]);
            item.append(p);
            if(connection.status==='pending')item.append(makeButton('Подтвердить подключение',async()=>{
                await client.studentConnection('student_invite_accept',{id:connection.id,confirmed:true});await refreshConnections();status('Подключение подтверждено.');
            }));
            connectionList.append(item);
        }
    };
    const refreshButton=makeButton('Обновить список подключений',refreshConnections);
    connectionPanel.append(connectionTitle,accountLabel,copyId,inviteLabel,checkInvite,invitePreview,refreshButton,connectionList);
    $('profile').append(connectionPanel);
    const loadProfile=async id=>{
        histories.forEach(clear=>clear());
        notificationForm.reset();clearLink();notificationState.textContent='Проверить подключение';
        const fields=profileForms.get(id);
        fields.form.hidden=true;
        studentsLink.hidden=true;calendarLink.hidden=true;studentCabinetLink.hidden=true;
        connectionPanel.hidden=true;invitePreview.replaceChildren();previewCode=null;connectionList.replaceChildren();accountId.value='';
        const data=await client.getProfile();
        studentCabinetLink.hidden=data.role!=='student'||client.scope!=='authenticated';
        studentsLink.hidden=data.role!=='teacher'||client.scope!=='authenticated';calendarLink.hidden=studentsLink.hidden;
        deletionButtons.forEach(button=>button.hidden=!client.deletionEnabled);
        fields.name.value=data.displayName||'';
        fields.role.textContent='Роль: '+({teacher:'Педагог',student:'Ученик'}[data.role]||'');
        fields.form.hidden=false;
        if(client.scope==='authenticated'){
            connectionPanel.hidden=false;
            await refreshConnections();
            if(incomingInvite){inviteInput.value=incomingInvite;try{await showPreview();}catch(e){status(e.message);}}
        }
    };
    const refreshRegistration=async()=>{
        initialized=false;
        $('accept-terms').checked=false;
        $('accept-personal-data').checked=false;
        const versions=await client.initialize();
        const contactDeliveryAvailable=client.emailDeliveryEnabled||client.telegramEnabled;
        $('open-confirmation').hidden=false;
        $('confirmation-form').hidden=!client.emailLinkEnabled;
        $('resend-code').hidden=true;
        $('send-code').textContent=client.emailLinkEnabled?'Отправить письмо повторно':'Получить код';
        $('confirmation-code').closest('label').hidden=client.emailLinkEnabled;
        $('confirmation-code').required=!client.emailLinkEnabled;
        $('confirmation-form').querySelector('button:not([type])').hidden=client.emailLinkEnabled;
        $('confirm-contact').querySelector('.legal-note').hidden=client.emailLinkEnabled;
        telegramConfirm.hidden=true;
        $('confirmation-status').textContent=client.emailLinkEnabled?'Откройте письмо MyVocalDiary и перейдите по ссылке. Она действует 24 часа. Если письмо не пришло, укажите почту, с которой зарегистрировались, и отправьте его повторно.':'Отправка кодов и подтверждение контактов будут доступны в следующем релизе.';
        const recoveryEntry=document.querySelector('#login [data-view="recovery"]');
        if(recoveryEntry)recoveryEntry.hidden=!contactDeliveryAvailable;
        const onboardingDescription=$('#onboarding p');
        if(onboardingDescription)onboardingDescription.textContent='Предварительный аккаунт создан. Контакт не подтверждён. Доступны только состояние аккаунта и информация о подтверждении контакта.';
        for(const [type,id] of [['terms','terms-link'],['personal_data_consent','personal-data-link']]){
            const link=$(id);
            link.href='./legal.php?'+new URLSearchParams({type,version:versions[type]});
            link.hidden=false;
        }
        let info=$('legal-information');
        if(!info){
            info=document.createElement('p');info.id='legal-information';
            $('registration-form').append(info);
        }
        info.replaceChildren();
        for(const [type,label] of [['privacy','Политика персональных данных'],['cookies','Политика cookie']]){
            if(!versions[type])continue;
            const link=document.createElement('a');
            link.textContent=label;link.target='_blank';link.rel='noopener noreferrer';
            link.href='./legal.php?'+new URLSearchParams({type,version:versions[type]});
            if(info.childNodes.length)info.append(' · ');
            info.append(link);
        }
        initialized=true;
    };
    $('registration-form').addEventListener('submit',e=>{
        e.preventDefault();
        const form=e.currentTarget;
        if(!form.reportValidity()||!checkMatch(true))return;
        run(async()=>{
            const contact=$('registration-contact').value;
            if(!initialized)throw new Error('Обновите страницу перед регистрацией.');
            const result=await client.register({displayName:$('registration-name').value,contact,
                password:form.querySelector('input[type=password]').value,
                passwordRepeat:$('repeat-password').value,role:$('registration-role').value,
                terms:$('accept-terms').checked,personalData:$('accept-personal-data').checked});
            pendingContact=contact;
            show('onboarding');
            status(result.emailLinkSent===true?'Письмо отправлено. Перейдите по ссылке в течение 24 часов.':result.emailLinkSent===false?'Аккаунт создан, но письмо не отправлено. Повторите отправку в разделе подтверждения.':'Предварительный аккаунт создан. Контакт не подтверждён; доступ ограничен.');
        });
    });
    $('open-confirmation').onclick=()=>{show('confirm-contact');$('confirmation-contact').value=pendingContact;};
    $('back-onboarding').onclick=()=>show('onboarding');
    $('onboarding-logout').onclick=()=>run(async()=>{await client.logout();clearIncoming();connectionPanel.hidden=true;histories.forEach(clear=>clear());pendingContact='';show('home');await refreshRegistration();});
    const telegramLink=document.createElement('a');
    telegramLink.target='_blank';telegramLink.rel='noopener noreferrer';
    telegramLink.textContent='Открыть Telegram';telegramLink.hidden=true;
    const telegramConfirm=document.createElement('button');
    telegramConfirm.type='button';telegramConfirm.textContent='Я подтвердил номер в Telegram';
    $('confirmation-form').append(telegramLink,telegramConfirm);
    telegramConfirm.onclick=()=>run(async()=>{
        await client.confirmTelegram();
        telegramLink.hidden=true;telegramLink.removeAttribute('href');
        show('profile');await loadProfile('profile');
        status('Номер подтверждён. Регистрация завершена.');
    });
    const issue=()=>run(async()=>{
        if(!$('confirmation-contact').reportValidity())return;
        const contact=$('confirmation-contact').value.trim();
        telegramLink.hidden=true;telegramLink.removeAttribute('href');
        if(client.emailLinkEnabled){
            if(!contact.includes('@'))throw new Error('Укажите электронную почту, с которой зарегистрировались.');
            await client.issueEmailLink(contact);
            status('Письмо отправлено. Ссылка действует 24 часа.');
            return;
        }
        if(!contact.includes('@')){
            if(!client.telegramEnabled)throw new Error('Подтверждение телефона пока недоступно.');
            const phone=contact.replace(/[\s()-]/g,'');
            if(!/^\+[1-9][0-9]{6,14}$/.test(phone))throw new Error('Введите номер в международном формате, начиная с +.');
            const result=await client.issueTelegram(phone);
            const url=new URL(result.url);
            if(url.origin!=='https://t.me')throw new Error('Некорректная ссылка Telegram');
            telegramLink.href=url.href;telegramLink.hidden=false;telegramConfirm.hidden=false;
            status('Откройте Telegram, нажмите Start, поделитесь своим номером и вернитесь для подтверждения.');
            return;
        }
        await client.issue(contact);
        status('Код отправлен. Введите его в течение 10 минут.');
    });
    $('send-code').addEventListener('click',issue);
    $('resend-code').addEventListener('click',issue);
    $('confirmation-form').addEventListener('submit',e=>{
        e.preventDefault();
        if(client.emailLinkEnabled)return;
        if(!e.currentTarget.reportValidity())return;
        run(async()=>{
            await client.confirm($('confirmation-code').value);
            show('profile');
            await loadProfile('profile');
            document.querySelector('#profile p').textContent='Контакт подтверждён. Аккаунт активирован.';
            status('Регистрация завершена.');
        });
    });
    const profile=async()=>{
        show('profile');
        await loadProfile('profile');
        document.querySelector('#profile p').textContent='Вы вошли в личный кабинет.';
    };
    document.querySelector('#login form').addEventListener('submit',e=>{
        e.preventDefault();
        const form=e.currentTarget;
        if(!form.reportValidity())return;
        run(async()=>{
            const loginContact=form.querySelector('input[autocomplete=username]').value;
            const result=await client.login(loginContact,form.querySelector('input[type=password]').value);
            if(result.scope==='onboarding'){
                pendingContact=loginContact;
                if(emailProof){await verifyEmailLink();return;}
                show('onboarding');
                status('Вы вошли в предварительный аккаунт. Контакт не подтверждён; доступ ограничен.');
                return;
            }
            await profile();
        });
    });
    const logout=document.querySelector('#profile button');
    logout.removeAttribute('data-view');
    logout.onclick=()=>run(async()=>{await client.logout();clearIncoming();connectionPanel.hidden=true;histories.forEach(clear=>clear());pendingContact='';show('home');await refreshRegistration();});
    const url=new URL(location.href);
    const profileProof=url.hash.match(/^#verify-profile-email=([a-f0-9]{64})$/)?.[1]||null;
    if(profileProof){url.hash='';history.replaceState(null,'',url.pathname+url.search);}
    const linkMatch=url.hash.match(/^#verify-email=([a-f0-9-]{36})\.([a-f0-9]{64})\.([a-f0-9]{64})$/);
    if(linkMatch){
        emailProof={claimId:linkMatch[1],credential:linkMatch[2],proof:linkMatch[3]};
        url.hash='';history.replaceState(null,'',url.pathname+url.search);
    }
    const verifyEmailLink=async()=>{
        if(!emailProof)return;
        show('onboarding');
        try{await client.confirmEmailLink(emailProof);emailProof=null;await profile();status('Почта подтверждена. Регистрация завершена.');}
        catch(e){emailProof=null;status('Не удалось подтвердить почту. Проверьте аккаунт и срок действия ссылки или запросите новое письмо.');}
    };
    let resetToken=url.searchParams.get('token');
    if(resetToken!==null){url.searchParams.delete('token');history.replaceState(null,'',url.pathname+url.search+url.hash);}
    const recoveryLink=document.createElement('a');
    recoveryLink.target='_blank';recoveryLink.rel='noopener noreferrer';
    recoveryLink.textContent='Открыть Telegram';recoveryLink.hidden=true;
    const recoveryConfirm=document.createElement('button');
    recoveryConfirm.type='button';recoveryConfirm.textContent='Я подтвердил номер';recoveryConfirm.hidden=true;
    $('recovery-form').append(recoveryLink,recoveryConfirm);
    recoveryConfirm.onclick=()=>run(async()=>{
        const result=await client.confirmTelegramRecovery();
        resetToken=result.token;
        recoveryLink.hidden=true;recoveryLink.removeAttribute('href');recoveryConfirm.hidden=true;
        show('reset-password');status('Введите новый пароль.');
    });
    $('recovery-form').addEventListener('submit',e=>{
        e.preventDefault();
        if(!e.currentTarget.reportValidity())return;
        run(async()=>{
            const contact=$('recovery-contact').value.trim();
            recoveryLink.hidden=true;recoveryLink.removeAttribute('href');recoveryConfirm.hidden=true;
            if(!contact.includes('@')){
                const phone=contact.replace(/[\s()-]/g,'');
                if(!/^\+[1-9][0-9]{6,14}$/.test(phone))throw new Error('Введите номер в международном формате, начиная с +.');
                const result=await client.issueTelegramRecovery(phone);
                const link=new URL(result.url);
                if(link.origin!=='https://t.me')throw new Error('Некорректная ссылка Telegram');
                recoveryLink.href=link.href;recoveryLink.hidden=false;recoveryConfirm.hidden=false;
                status('Подтвердите свой номер в Telegram и вернитесь сюда.');
                return;
            }
            await client.requestRecovery(contact);
            status('Если контакт подтверждён, мы отправим ссылку для восстановления.');
        });
    });
    $('reset-form').addEventListener('submit',e=>{
        e.preventDefault();
        if(!e.currentTarget.reportValidity())return;
        const password=$('new-password').value,repeat=$('new-password-repeat').value;
        if(password!==repeat){status('Пароли не совпадают.');return;}
        run(async()=>{
            await client.resetPassword(resetToken,password,repeat);
            show('login');
            status('Пароль изменён. Войдите с новым паролем.');
        });
    });
    run(async()=>{
        await refreshRegistration();
        if(profileProof){
            if(client.scope!=='authenticated'){show('home');status('Откройте ссылку в браузере, в котором запросили подтверждение.');return;}
            try{
                await client.confirmProfileContact('email',profileProof);
                location.replace('./?view=student#profile-confirmed');return;
            }catch(e){await profile();status(e.message);return;}
        }
        if(client.scope==='authenticated')await profile();
        else if(emailProof&&client.scope==='onboarding')await verifyEmailLink();
        else if(emailProof){show('login');status('Войдите в предварительный аккаунт, чтобы подтвердить почту.');}
        else if(client.scope==='onboarding'){show('onboarding');}
        else if(resetToken&&/^[a-f0-9]{64}$/.test(resetToken))show('reset-password');
        else if(incomingInvite&&client.scope==='guest'){show('home');status('Войдите или зарегистрируйтесь, чтобы принять приглашение педагога.');}
        else if(client.scope==='guest'&&client.resumeAvailable)show('home');
    });
}

