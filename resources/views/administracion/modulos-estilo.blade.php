@if(session('exito'))<p class="mod-aviso" role="status">{{ session('exito') }}</p>@endif
@if($errors->any())<div class="mod-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<style>
.mod-panel { margin: 24px 0; } .mod-panel h1 { font-size: 1.8rem; font-weight: bold; margin-bottom: 18px; }
.mod-panel h2 { font-size: 1.3rem; font-weight: bold; margin: 20px 0; }
.mod-panel label { display: block; margin: 16px 0 6px; } .mod-panel input:not([type=checkbox]), .mod-panel select, .mod-panel textarea { width: 100%; padding: 10px; border: 1px solid #80988a; border-radius: 7px; background: white; }
.mod-panel button,.mod-boton { display: inline-block; padding: 9px 15px; margin: 8px 5px 8px 0; background: #166534; color: white; border-radius: 8px; }
.mod-panel table { width: 100%; border-collapse: collapse; background: white; } .mod-panel th,.mod-panel td { padding: 12px; border-bottom: 1px solid #ddd; text-align: left; }
.mod-tabla { overflow-x: auto; } .mod-form { max-width: 700px; } .mod-aviso { padding: 14px; background: #dcfce7; } .mod-error { padding: 14px; background: #fee2e2; }
</style>
