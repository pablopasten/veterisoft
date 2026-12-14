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
