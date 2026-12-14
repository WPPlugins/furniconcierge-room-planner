/* 2.0.0-rc5 (D10): 2D settings screen. Native navigation; warn before discarding an edited form. No remote requests. */
(function(){
  'use strict';
  function init(){
    var root=document.querySelector('.furnic-sh');
    if(!root)return;
    root.querySelectorAll('.widefat').forEach(function(table){
      var scroll=document.createElement('div');
      scroll.className='furnic-sh-table-scroll';
      scroll.tabIndex=0;
      scroll.setAttribute('role','region');
      scroll.setAttribute('aria-label',(window.furnicPlannerAdminL10n||{}).table||'2D compositions table');
      table.parentNode.insertBefore(scroll,table);
      scroll.appendChild(table);
    });
    var forms=Array.from(root.querySelectorAll('form'));
    function value(form){
      return JSON.stringify(Array.from(new FormData(form).entries()));
    }
    var initial=forms.map(value),submitting=false;
    forms.forEach(function(form){
      form.addEventListener('submit',function(){
        submitting=true;
      });
    });
    window.addEventListener('beforeunload',function(event){
      if(!submitting&&forms.some(function(form,index){
        return value(form)!==initial[index];
      })){
        event.preventDefault();
        event.returnValue='';
      }
    });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);
  else init();
})();

