/* 2.3.4 : « Masquer » une mention de l'extension Pro sans quitter l'écran (les saisies non enregistrées sont gardées). Le lien reste un
   lien ordinaire (nonce compris) : sans script, il masque la mention et recharge la page. */
document.addEventListener('click', function (e) {
	var a = e.target && e.target.closest ? e.target.closest('.furnic-pro-hint-close') : null;
	if (!a || !window.fetch) {
		return;
	}
	e.preventDefault();
	var box = a.closest('.furnic-pro-hint');
	fetch(a.href, { credentials: 'same-origin' }).then(function (r) {
		if (r.ok && box) {
			box.remove();
		} else {
			window.location.href = a.href;
		}
	}).catch(function () {
		window.location.href = a.href;
	});
});
