<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <h2>Parola değiştir</h2>
    <form method="post">
        <?=V::csrf()?>
        <?=V::field('current_password','Mevcut parola','password')?>
        <?=V::field('new_password','Yeni parola','password')?>
        <?=V::field('confirmation','Yeni parola (tekrar)','password')?>
        <button class="btn btn-primary">Parolayı değiştir</button>
    </form>
</section>
