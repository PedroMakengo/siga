// Portal instalável (RF-20): regista o service worker e guarda as marcações confirmadas, para mostrar o QR sem rede.
const raiz = document.querySelector('meta[name="base-url"]').content;
const aviso = document.getElementById('sem-ligacao');
const mostrarLigacao = () => { aviso.hidden = navigator.onLine; };

window.addEventListener('online', mostrarLigacao);
window.addEventListener('offline', mostrarLigacao);
mostrarLigacao();

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register(`${raiz}sw.js`, { scope: raiz }).catch(() => { /* sem HTTPS, o portal funciona na mesma */ });
  const paginas = [...document.querySelectorAll('[data-guardar]')].map((e) => e.dataset.guardar);
  if (paginas.length) {
    navigator.serviceWorker.ready.then((registo) => registo.active?.postMessage({ guardar: paginas }));
  }
}
