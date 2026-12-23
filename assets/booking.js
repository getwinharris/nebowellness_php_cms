(() => {
    'use strict';
    const root = document.querySelector('[data-booking]');
    if (!root) return;
    const config = JSON.parse(root.dataset.booking);
    const el = name => root.querySelector('#book-' + name);
    const form = el('details'), error = el('error');
    const dateLabel = (day, options = {weekday:'short',day:'numeric',month:'short',year:'numeric'}) =>
        new Date(day + 'T12:00:00Z').toLocaleDateString('en-GB', {...options,timeZone:'UTC'});
    const money = row => new Intl.NumberFormat('en-IN',{style:'currency',currencyDisplay:'code',currency:row.currency,minimumFractionDigits:0}).format(row.fee_minor / 100);
    const service = () => config.fees.find(f => f.id === root.querySelector('[name=service_id]:checked')?.value);
    let active = config.current, slots = {}, day = '', time = '', month = '', busy = false;
    let offset = config.now * 1000 - Date.now();
    const now = () => Math.floor((Date.now() + offset)/1000);
    const when = row => dateLabel(row.preferred_date) + ' · ' + row.preferred_time + ' (' + row.timezone + ')';
    function report(message) {
        error.hidden = !message;
        error.textContent = message;
        if (message) error.focus();
    }
    function show(step, focus = true) {
        report('');
        for (const section of root.querySelectorAll('[data-book-step]')) section.hidden = Number(section.dataset.bookStep) !== step;
        root.querySelectorAll('.booking-progress li').forEach((item,index) => {
            if (index+1 === step) item.setAttribute('aria-current','step');
            else item.removeAttribute('aria-current');
            item.classList.toggle('done',index+1 < step);
            item.firstElementChild.textContent = index+1 < step ? '' : index+1;
        });
        el('held').hidden = !active || !['held','payment_pending'].includes(active.status);
        if (!el('held').hidden) el('when').textContent = when(active);
        if (focus) {
            root.querySelector('[data-book-step]:not([hidden]) h2').focus({preventScroll:true});
            root.querySelector('.booking-progress').scrollIntoView({block:'start'});
        }
    }
    async function post(action, fields = {}) {
        const response = await fetch('/book', {method:'POST',body:new URLSearchParams({_csrf:config.csrf, action, id:active?.id || '', ...fields})});
        const result = await response.json().catch(() => null);
        if (!response.ok || !result || result.error) throw new Error(result?.error || 'Please reload to check your reservation.');
        if (result.now) offset = result.now * 1000 - Date.now();
        return result;
    }
    async function run(button, work) {
        if (busy) return;
        busy = true;
        report('');
        button.setAttribute('aria-busy','true');
        root.querySelector('.booking-surface').inert = true;
        let failure;
        try { await work(); }
        catch (e) { failure = e instanceof TypeError ? 'Connection interrupted. Reload to check your reservation.' : e.message; }
        finally {
            button.removeAttribute('aria-busy');
            root.querySelector('.booking-surface').inert = false;
            busy = false;
            if (failure) report(failure);
            else if (document.activeElement === document.body) root.querySelector('[data-book-step]:not([hidden]) h2').focus({preventScroll:true});
        }
    }
    const on = (name, work) => el(name).addEventListener('click', () => run(el(name),work));
    function updateTerms() {
        const fee = service();
        el('calendar').disabled = !fee;
        if (fee) el('terms').textContent = fee.price + (fee.payment_enabled ? ' · Pay online to confirm' : ' · No online payment required');
    }
    function option(label, kind, value, selected) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.dataset[kind] = value;
        button.setAttribute('aria-pressed',String(selected));
        return button;
    }
    function renderTimes() {
        el('day').textContent = day ? dateLabel(day) : 'Choose an available day';
        el('times').replaceChildren(...(slots[day] || []).map(t => option(t,'time',t,t === time)));
        el('slot').textContent = time ? 'Selected · ' + time + ' · ' + service().duration :
            !Object.keys(slots).length ? 'No appointments are available. Try another consultation or contact us.' : '';
        el('hold').disabled = !time;
    }
    function calendar() {
        const first = month + '-01';
        const days = Object.keys(slots);
        el('month').textContent = dateLabel(first,{month:'long',year:'numeric'});
        el('prev-month').disabled = month <= config.today.slice(0,7);
        el('next-month').disabled = !days.length || month >= days.at(-1).slice(0,7);
        const start = new Date(first + 'T12:00:00Z');
        const count = new Date(Date.UTC(start.getUTCFullYear(),start.getUTCMonth()+1,0)).getUTCDate();
        el('days').replaceChildren();
        for (let i=1;i<=count;i++) {
            const key = month + '-' + String(i).padStart(2,'0');
            const button = option(i,'date',key,key===day);
            button.disabled = !slots[key]?.length;
            button.setAttribute('aria-label',dateLabel(key));
            if (i===1) button.style.gridColumnStart = String(start.getUTCDay()+1);
            el('days').append(button);
        }
        renderTimes();
    }
    async function availability() {
        const fee = service();
        if (!fee) { location.reload(); return; }
        const data = await post('availability',{service_id:fee.id});
        slots = data.slots;
        day = slots[day]?.length ? day : Object.keys(slots)[0] || '';
        time = '';
        month = (day || config.today).slice(0,7);
        el('package').textContent = [fee.title, fee.duration, fee.price].join(' · ');
        calendar();
        show(2);
    }
    root.querySelectorAll('[name=service_id]').forEach(input => input.addEventListener('change',updateTerms));
    on('calendar',availability);
    on('refresh',availability);
    el('change-service').onclick = () => { day = ''; show(1); };
    for (const direction of [-1,1]) {
        el(direction===1?'next-month':'prev-month').onclick = () => {
            const date = new Date(month + '-01T12:00:00Z');
            date.setUTCMonth(date.getUTCMonth()+direction);
            month = date.toISOString().slice(0,7);
            day = time = '';
            calendar();
        };
    }
    el('days').onclick = e => {
        if (!e.target.dataset.date) return;
        day = e.target.dataset.date;
        time = '';
        for (const item of el('days').children) item.setAttribute('aria-pressed',String(item===e.target));
        renderTimes();
    };
    el('times').onclick = e => {
        if (!e.target.dataset.time) return;
        time = e.target.dataset.time;
        for (const item of el('times').children) item.setAttribute('aria-pressed',String(item===e.target));
        el('slot').textContent = 'Selected · ' + time + ' · ' + service().duration;
        el('hold').disabled = false;
    };
    on('hold',async () => {
        const fee = service();
        const result = await post('hold',{service_id:fee.id,revision:fee.revision,date:day,time});
        active = result.booking;
        show(3);
        tick();
    });
    on('change-time',async () => {
        if (active && active.expires > now()) await post('release');
        active = null;
        show(1);
        await availability();
    });
    function summary(target,details) {
        const fields = [
            ['Consultation',active.service_title],['Fee',money(active)],['Date and time',when(active)],
            ['Duration',(active.end-active.start)/60 + ' minutes'],['Visit', (active.visit_mode || details?.visit_mode)==='clinic'?'In clinic':'Online video call']
        ];
        if (details) fields.push(['Full name',details.name],['Email',details.email],['Phone',details.phone]);
        el(target).replaceChildren(...fields.map(([title,value]) => {
            const cell = document.createElement('div');
            const label = document.createElement('dt'), detail = document.createElement('dd');
            label.textContent = title;
            detail.textContent = value;
            cell.append(label,detail);
            return cell;
        }));
    }
    if (el('send-code')) {
        on('send-code',async () => {
            if (!form.elements.email.reportValidity() || !form.elements.phone.reportValidity()) return;
            await post('send_code',{email:form.elements.email.value,phone:form.elements.phone.value});
            el('code-status').textContent='Code requested. Check your messages.';
        });
        for (const name of ['email','phone']) form.elements[name].oninput = () => {
            form.elements.otp.value = '';
            el('code-status').textContent = '';
        };
    }
    function review(details) {
        const pending = active.status === 'payment_pending';
        summary('summary',details);
        el('payment-info').textContent = pending ? 'Complete payment before the timer ends to confirm your appointment.' :
            active.payment_enabled ? 'Payment is required to confirm this appointment.' : 'No online payment is required to reserve this appointment.';
        el('confirm').textContent = active.payment_enabled ? 'Continue to payment →' : 'Confirm appointment';
        el('confirm').hidden = el('edit').hidden = pending;
        el('pay').hidden = !pending;
        el('pay').elements.id.value = active.id;
        show(4);
    }
    let reviewed;
    form.onsubmit = event => {
        event.preventDefault();
        reviewed = Object.fromEntries(new FormData(form));
        review(reviewed);
    };
    el('edit').onclick = () => show(3);
    on('confirm',async () => {
        let result;
        try { result = await post('confirm',reviewed); }
        catch (e) { show(3); throw e; }
        active = result.booking;
        resume();
    });
    const restart = async () => { await post('restart'); location.assign('/book'); };
    on('restart',restart);
    on('new-time',restart);
    function resume() {
        if (!active) return;
        if (active.status === 'confirmed' || active.status === 'payment_review') {
            const confirmed = active.status === 'confirmed';
            el('reference').textContent = active.id;
            el('notification').textContent = !confirmed ? '' : active.email_status==='sent' ?
                'Confirmation sent to your booking email. Check your spam folder if it doesn’t arrive.' :
                'Save your booking reference. Email delivery has not been confirmed.';
            summary('receipt');
            for (const link of root.querySelectorAll('[data-visit-link]')) {
                link.href = link.pathname + '?visit=' + encodeURIComponent(active.id);
            }
            el('arrival').textContent = active.visit_mode==='clinic' ? 'In-clinic appointment · ' + (config.address || 'Contact us for directions.') :
                'For your online visit, check your camera and microphone. Contact the clinic if you need joining instructions.';
            if (!confirmed) {
                el('confirmed').textContent = 'Payment needs review';
                el('contact').hidden = false;
                el('restart').textContent = 'Leave this payment for review and start again';
                el('arrival').textContent = 'Your appointment is not confirmed. Please contact the clinic with this reference before paying again.';
                root.querySelectorAll('[data-book-step="5"] h3, [data-book-step="5"] h3 + p, [data-book-step="5"] a:not(#book-contact)').forEach(node => node.hidden=true);
            }
            show(5);
        } else if (active.status==='payment_pending') review();
        else {
            const choice = [...root.querySelectorAll('[name=service_id]')].find(item => item.value===active.service_id);
            if (choice) choice.checked = true;
            day = active.preferred_date;
            show(3);
        }
    }
    function tick() {
        if (!active || !['held','payment_pending'].includes(active.status)) return;
        const left = Math.max(0,active.expires - now());
        el('countdown').textContent = Math.floor(left/60) + ':' + String(left%60).padStart(2,'0');
        if (!left && active.status === 'payment_pending') {
            el('checkout').hidden = true;
            el('new-time').hidden = false;
            el('held').hidden = true;
            el('payment-info').textContent = 'This hold has expired. If you paid, check payment status before choosing another time.';
            return;
        }
        if (!left && !busy) {
            active = null;
            if (!service()) { location.reload(); return; }
            show(1);
            report('Your hold has expired. Choose a time again, or reload to check a payment already made.');
        }
    }
    updateTerms();
    resume();
    tick();
    if (config.notice) report(config.notice);
    if (config.verify && active?.status === 'payment_pending') el('pay').requestSubmit(el('verify'));
    setInterval(tick,1000);
    window.addEventListener('pageshow',e => { if (e.persisted) location.reload(); });
})();
