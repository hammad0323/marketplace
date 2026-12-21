(function(){
  // image field: live preview of uploaded file / typed path
  document.querySelectorAll('[data-img-field]').forEach(function(w){
    var prev=w.querySelector('[data-preview]'),file=w.querySelector('[data-file]'),path=w.querySelector('[data-path]');
    function show(u){prev.style.backgroundImage=u?"url('"+u+"')":'';prev.innerHTML=u?'':'<i class="bi bi-image"></i>';w.dispatchEvent(new CustomEvent('imgchange',{bubbles:true,detail:u}));}
    file&&file.addEventListener('change',function(){if(file.files[0])show(URL.createObjectURL(file.files[0]));});
    path&&path.addEventListener('input',function(){var v=path.value.trim();show(v?(/^(https?:)?\/\//.test(v)?v:'../'+v):'');});
  });
  // media picker
  var target=null;
  document.addEventListener('click',function(e){
    var p=e.target.closest('[data-pick]'); if(p){target=p.closest('[data-img-field]');}
    var m=e.target.closest('.media-item');
    if(m&&target){var inp=target.querySelector('[data-path]');inp.value=m.dataset.src;inp.dispatchEvent(new Event('input'));
      var f=target.querySelector('[data-file]');if(f)f.value='';
      bootstrap.Modal.getInstance(document.getElementById('mediaModal')).hide();}
    var c=e.target.closest('[data-confirm]'); if(c&&!confirm(c.dataset.confirm)){e.preventDefault();}
  });
  // repeater
  document.querySelectorAll('[data-repeater]').forEach(function(r){
    var list=r.querySelector('[data-rows]'),tpl=r.querySelector('template');
    r.querySelector('[data-add]').addEventListener('click',function(){list.insertAdjacentHTML('beforeend',tpl.innerHTML);bindIcons(list.lastElementChild);});
    list.addEventListener('click',function(e){
      var row=e.target.closest('.repeater-row'); if(!row)return;
      if(e.target.closest('[data-del]'))row.remove();
      if(e.target.closest('[data-up]')&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
      if(e.target.closest('[data-down]')&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
    });
    list.querySelectorAll('.repeater-row').forEach(bindIcons);
  });
  function bindIcons(row){var i=row.querySelector('[data-icon-input]'),p=row.querySelector('[data-icon-prev]');if(!i||!p)return;
    i.addEventListener('input',function(){p.innerHTML='<i class="bi '+i.value+'"></i>';});}
  // char counters
  document.querySelectorAll('[data-count-max]').forEach(function(el){
    var out=document.createElement('div');out.className='char-count text-muted';el.after(out);
    function u(){var n=el.value.length,m=+el.dataset.countMax;out.textContent=n+' / '+m+' characters';out.className='char-count '+(n>m?'text-danger':'text-muted');}
    el.addEventListener('input',u);u();
  });
})();
