export class RegistrationClient {
    #csrf = null;
    #versions = null;
    scope = 'guest';
    deletionEnabled = false;
    resumeAvailable = false;
    emailDeliveryEnabled = false;
    emailLinkEnabled = false;
    telegramEnabled = false;
    async initialize() {
        const response = await fetch('./register.php', {credentials:'same-origin',cache:'no-store'});
        if (!response.ok) throw new Error('Регистрация пока недоступна');
        const data = await response.json();
        if (!data.csrf || !data.documentVersions) throw new Error('Регистрация пока недоступна');
        this.#csrf = data.csrf;
        this.scope = data.scope || 'guest';
        this.deletionEnabled = data.accountDeletionRequestsEnabled === true;
        this.resumeAvailable = data.resumeAvailable === true;
        this.emailDeliveryEnabled = data.emailDeliveryEnabled === true;
        this.emailLinkEnabled = data.emailLinkEnabled === true;
        this.telegramEnabled = data.telegramEnabled === true;
        this.#versions = data.documentVersions;
        return {...this.#versions};
    }
    async #send(payload) {
        if (!this.#csrf) throw new Error('Сначала откройте форму регистрации');
        const response = await fetch('./register.php', {
            method:'POST',credentials:'same-origin',cache:'no-store',
            headers:{'Content-Type':'application/json','X-CSRF-Token':this.#csrf},
            body:JSON.stringify(payload)
        });
        if (!response.ok) {
            const error = await response.json().catch(()=>null);
            if (response.status === 429 && error?.error === 'email_link_unavailable')
                throw new Error('Проверьте почту, указанную при регистрации. Повторная отправка возможна не чаще раза в минуту; действуют дополнительные ограничения частоты.');
            if (response.status === 503 && error?.error === 'delivery_unavailable')
                throw new Error('Отправка сообщений временно недоступна. Попробуйте позже.');
            const messages = {
                lesson_not_found:'Занятие не найдено.',
                lesson_not_scheduled:'Занятие уже отменено.',
                slot_unavailable:'Это время больше недоступно. Обновите расписание.',
                lesson_overlap:'В выбранное время уже есть занятие.',
                invalid_lesson:'Проверьте ученика, дату, время и продолжительность.',
                invalid_student_data:'Проверьте данные ученика или код приглашения.',
                invitation_unavailable:'Приглашение недоступно, просрочено или уже использовано.',
                account_already_connected:'Этот аккаунт уже связан с карточкой у данного педагога.',
                student_not_found:'Ученик недоступен. Обновите список.',
                teacher_required:'Раздел доступен преподавателям.',
                session_required:'Войдите в аккаунт преподавателя.',
                session_expired:'Сессия устарела. Обновите страницу и заполните форму заново.',
                invalid_request:'Не удалось проверить запрос. Обновите страницу и повторите попытку.',
                invalid_role:'Выберите роль: педагог или ученик.',
                invalid_contact:'Введите корректный email или телефон в международном формате.',
                contact_rate_limited:'Повторная отправка пока недоступна. Подождите минуту или попробуйте позже.',
                contact_unavailable:'Контакт уже подтверждён или недоступен. Обновите профиль.',
                contact_not_confirmed:'Не удалось подтвердить контакт. Проверьте подтверждение, срок действия или доступность контакта.',
                password_mismatch:'Пароли не совпадают.',
                invalid_password:'Пароль должен содержать не менее 8 символов.',
                invalid_name:'Укажите корректное имя.',
                consent_required:'Подтвердите обязательные согласия.',
                consent_version_changed:'Документы обновились. Обновите страницу и ознакомьтесь с новой версией.',
                registration_not_completed:'Не удалось создать аккаунт. Если уже регистрировались, попробуйте войти. Иначе повторите попытку позже.',
                invalid_credentials:'Не удалось войти. Проверьте почту или телефон и пароль.',
                session_exists:'Сессия уже существует. Обновите страницу.',
                registration_unavailable:'Сервис временно недоступен. Попробуйте позже.',
            };
            throw new Error(Object.hasOwn(messages,error?.error) ? messages[error.error] : 'Не удалось выполнить операцию. Проверьте данные и повторите попытку.');
        }
        return response.json();
    }
    async register({displayName,contact,password,passwordRepeat,role,terms,personalData}) {
        if (terms !== true || personalData !== true || !this.#versions) throw new Error('Необходимо принять обязательные документы');
        const result = await this.#send({action:'register',displayName,contact,password,passwordRepeat,role,consents:{
            terms:{accepted:true,version:this.#versions.terms},
            personal_data_consent:{accepted:true,version:this.#versions.personal_data_consent}
        }});
        this.#csrf = null;
        this.scope = 'onboarding';
        return result;
    }
    async resumeRegistration(password) {
        const result=await this.#send({action:'resume_registration',password});
        this.#csrf=null;
        this.scope='onboarding';
        this.resumeAvailable=false;
        return result;
    }
    async issueEmailLink(contact) { if (!this.#csrf) await this.initialize(); return this.#send({action:'issue_email_link',contact}); }
    async confirmEmailLink(proof) {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'confirm_email_link',...proof});
        this.#csrf=null;this.scope='authenticated';return result;
    }
    async issue(contact) { if (!this.#csrf) await this.initialize(); return this.#send({action:'issue_contact',contact}); }
    async issueTelegram(phone) {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'issue_telegram',phone});
    }
    async confirmTelegram() {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'confirm_telegram'});
        this.#csrf=null;this.scope='authenticated';
        return result;
    }
    async confirm(code) {
        if (!this.#csrf) await this.initialize();
        const result = await this.#send({action:'confirm_contact',code});
        this.#csrf = null;
        this.scope = 'authenticated';
        return result;
    }
    async login(contact,password) {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'login',contact,password});
        this.#csrf=null;
        this.scope=result.scope||'authenticated';
        return result;
    }
    async requestAccountDeletion() {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'request_account_deletion',confirmed:true});
        this.#csrf=null;this.scope='guest';
        return result;
    }
    async exportPersonalData() {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'export_personal_data'});
    }
    async consentHistory(after=0) {
        if (!this.#csrf) await this.initialize();
        return (await this.#send({action:'consent_history',after})).events;
    }
    async notificationLink(action,fields={}) {
        if (!this.#csrf) await this.initialize();
        if (!['notification_link_status','begin_notification_link','confirm_notification_link','unlink_notification'].includes(action)) throw new Error('Недопустимая операция');
        return this.#send({...fields,action});
    }
    async booking(action,fields={}) {
        if (!this.#csrf) await this.initialize();
        if (!['booking_slots','booking_request','booking_decide'].includes(action)) throw new Error('Недопустимая операция');
        return this.#send({...fields,action});
    }
    async calendar(action='calendar_list',fields={}) {
        if (!this.#csrf) await this.initialize();
        if (!['calendar_list','calendar_create','calendar_move','calendar_cancel','calendar_week_get','calendar_week_save','calendar_exceptions_get','calendar_exceptions_save'].includes(action)) throw new Error('Недопустимая операция');
        return this.#send({...fields,action});
    }
    async students(action='students_list',fields={}) {
        if (!this.#csrf) await this.initialize();
        if (!['students_list','students_create','students_update','students_disable','students_restore'].includes(action)) throw new Error('Недопустимая операция');
        return (await this.#send({...fields,action})).students;
    }
    async studentConnection(action,fields={}) {
        if (!this.#csrf) await this.initialize();
        if (!['students_invite','students_invite_id','students_revoke_invite','student_connections','student_invite_preview','student_invite_accept'].includes(action)) throw new Error('Недопустимая операция');
        return this.#send({...fields,action});
    }
    async studentLessons(from) {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'student_lessons',from});
    }
    async issueProfileContact(channel,contact,password,newContact=null) {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'issue_profile_contact',channel,contact,password,newContact});
    }
    async confirmProfileContact(channel,proof='') {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'confirm_profile_contact',channel,proof});
    }
    async studentProfileContacts() {
        if (!this.#csrf) await this.initialize();
        return (await this.#send({action:'student_profile_contacts'})).contacts;
    }
    async getProfile() {
        if (!this.#csrf) await this.initialize();
        return (await this.#send({action:'get_profile'})).profile;
    }
    async updateProfile(displayName) {
        if (!this.#csrf) await this.initialize();
        return (await this.#send({action:'update_profile',displayName})).profile;
    }
    async logout() {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'logout'});
        this.#csrf=null;
        this.scope='guest';
        return result;
    }
    async issueTelegramRecovery(phone) {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'issue_telegram_recovery',phone});
    }
    async confirmTelegramRecovery() {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'confirm_telegram_recovery'});
    }
    async requestRecovery(contact) {
        if (!this.#csrf) await this.initialize();
        return this.#send({action:'request_recovery',contact});
    }
    async resetPassword(token,newPassword,passwordRepeat) {
        if (!this.#csrf) await this.initialize();
        const result=await this.#send({action:'reset_password',token,newPassword,passwordRepeat});
        this.#csrf=null;
        return result;
    }
}

