document.querySelectorAll('[data-booking]').forEach(form=>{
  const doctor=form.querySelector('[name=doctor_id]'),service=form.querySelector('[name=service_id]'),date=form.querySelector('[data-date]'),slots=form.querySelector('[name=starts_at]');
  let controller;
  const load=async()=>{
    controller?.abort(); controller=new AbortController(); slots.replaceChildren(new Option('Selecciona médico, servicio y fecha',''));
    if(!doctor.value||!service.value||!date.value)return;
    slots.disabled=true;
    try{
      const params=new URLSearchParams({doctor_id:doctor.value,service_id:service.value,date:date.value});
      const response=await fetch(form.dataset.slots+'?'+params,{signal:controller.signal,headers:{Accept:'application/json'}});
      if(!response.ok)throw new Error('availability');
      const values=await response.json();slots.replaceChildren(new Option(values.length?'Selecciona un horario':'No hay horarios disponibles',''));
      values.forEach(v=>slots.add(new Option(v.label,v.value)));
    }catch(error){if(error.name!=='AbortError')slots.replaceChildren(new Option('No se pudo cargar. Reintenta cambiando la fecha.',''));}
    finally{slots.disabled=false;}
  };
  [doctor,service,date].forEach(input=>input.addEventListener('change',load));
});
document.querySelectorAll('[data-schedule]').forEach(editor=>{
  const hidden=editor.querySelector('input[type=hidden]'),rows=editor.querySelector('[data-rows]');
  const days=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
  const sync=()=>{hidden.value=JSON.stringify([...rows.children].map(row=>({day:Number(row.querySelector('select').value),start:row.querySelector('[data-start]').value,end:row.querySelector('[data-end]').value})));};
  const add=(value={day:1,start:'09:00',end:'18:00'})=>{
    const row=document.createElement('div');row.className='schedule-row';
    const day=document.createElement('select');day.setAttribute('aria-label','Día de atención');days.forEach((name,i)=>day.add(new Option(name,String(i+1))));day.value=value.day;
    const start=document.createElement('input');start.type='time';start.value=value.start;start.dataset.start='';start.setAttribute('aria-label','Hora de inicio');start.required=true;
    const end=document.createElement('input');end.type='time';end.value=value.end;end.dataset.end='';end.setAttribute('aria-label','Hora de término');end.required=true;
    const remove=document.createElement('button');remove.type='button';remove.textContent='×';remove.setAttribute('aria-label','Eliminar tramo');remove.addEventListener('click',()=>{row.remove();sync();});
    row.append(day,start,end,remove);row.addEventListener('change',sync);rows.append(row);sync();
  };
  let initial=[];try{initial=JSON.parse(hidden.value||'[]');}catch{}initial.forEach(add);
  editor.querySelector('[data-add]').addEventListener('click',()=>add());editor.closest('form').addEventListener('submit',sync);
});
document.querySelectorAll('form[data-confirm]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm(form.dataset.confirm))event.preventDefault();}));

document.querySelectorAll('[data-clinic-registration]').forEach(form=>{
  const name=form.querySelector('[name=name]'),address=form.querySelector('[name=slug]'),preview=form.querySelector('[data-clinic-address-preview]');
  const normalize=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');
  const show=()=>{
    let value=address.value.trim();
    if(/^https?:\/\//i.test(value)||/^(www\.)?veterisoft\.cl\//i.test(value)){
      try{value=new URL(/^https?:/i.test(value)?value:'https://'+value).pathname.replace(/^\/|\/$/g,'');value=decodeURIComponent(value);}catch{}
    }
    const automatic=!value;value=normalize(value||name.value);
    if(automatic && value){if(!/^[a-z]/.test(value)||value.length<3)value='clinica-'+value;value=value.slice(0,60).replace(/-+$/g,'');}
    preview.textContent=value?'Tu portal: veterisoft.cl/'+value:'';
  };
  name.addEventListener('input',show);address.addEventListener('input',show);show();
});

// Home: keyboard-accessible product views and progressive scroll reveals.
document.querySelectorAll('[data-product-showcase]').forEach(showcase=>{
  const tabs=[...showcase.querySelectorAll('[role=tab]')];
  const select=tab=>{
    tabs.forEach(item=>{
      const active=item===tab;
      item.setAttribute('aria-selected',String(active));item.tabIndex=active?0:-1;
      document.getElementById(item.getAttribute('aria-controls')).hidden=!active;
    });
  };
  tabs.forEach((tab,index)=>{
    tab.addEventListener('click',()=>select(tab));
    tab.addEventListener('keydown',event=>{
      let next;
      if(event.key==='ArrowRight')next=(index+1)%tabs.length;
      if(event.key==='ArrowLeft')next=(index+tabs.length-1)%tabs.length;
      if(event.key==='Home')next=0;
      if(event.key==='End')next=tabs.length-1;
      if(next!==undefined){event.preventDefault();select(tabs[next]);tabs[next].focus();}
    });
  });
});
if('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches){
  const home=document.querySelector('.landing-home');
  if(home){
    const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
      if(entry.isIntersecting){entry.target.classList.add('is-visible');observer.unobserve(entry.target);}
    }),{threshold:0.08});
    home.querySelectorAll('[data-reveal]').forEach(element=>observer.observe(element));
    home.classList.add('reveal-ready');
  }
}
