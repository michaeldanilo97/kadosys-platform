<?php use Neo\Core\View; ?>
<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;color:#0F172A">
    <h2 style="color:#0D9488">NeoCable Intelligence</h2>
    <p>Olá, <?= View::e($nome) ?>.</p>
    <p>Recebemos um pedido para criar uma nova senha. O link abaixo vale por 1 hora e só pode ser usado uma vez:</p>
    <p><a href="<?= View::e($link) ?>" style="display:inline-block;padding:12px 20px;background:#0D9488;color:#fff;border-radius:8px;text-decoration:none">Criar nova senha</a></p>
    <p style="color:#64748B;font-size:13px">Se não foi você, ignore este e-mail: sua senha atual continua valendo.</p>
</div>
