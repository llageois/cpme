const app = document.querySelector<HTMLDivElement>('#app')!;

let token = '';

app.innerHTML = `
  <div style="font-family: system-ui; max-width: 900px; margin: 24px auto; padding: 0 12px;">
    <h1>CPME – Dev Test</h1>
    <p><b>Note :</b> l'UI est volontairement minimale. Pour le rendu final, Angular est prioritaire (ou Symfony UX/Twig justifié).</p>

    <h2>Login</h2>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <input id="email" placeholder="email" value="admin@cpme.test" />
      <input id="pwd" placeholder="password" type="password" value="admin123" />
      <button id="btnLogin">Se connecter</button>
    </div>
    <pre id="loginOut" style="background:#f6f6f6;padding:10px;border-radius:8px;overflow:auto;"></pre>

    <h2>Tickets</h2>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <button id="btnList">Lister</button>
      <input id="q" placeholder="search q (SQLi volontaire)" />
      <button id="btnSearch">Search</button>
    </div>
    <pre id="out" style="background:#f6f6f6;padding:10px;border-radius:8px;overflow:auto;"></pre>
  </div>
`;

const loginOut = document.querySelector<HTMLPreElement>('#loginOut')!;
const out = document.querySelector<HTMLPreElement>('#out')!;

async function api(path: string, opts: RequestInit = {}) {
  const headers: Record<string,string> = {
    'Content-Type': 'application/json',
    ...(opts.headers as any || {}),
  };
  if (token) headers['Authorization'] = `Bearer ${token}`;
  const res = await fetch(`http://localhost:8000${path}`, { ...opts, headers });
  const txt = await res.text();
  let data: any;
  try { data = JSON.parse(txt); } catch { data = txt; }
  if (!res.ok) throw new Error(`${res.status}: ${typeof data === 'string' ? data : JSON.stringify(data)}`);
  return data;
}

document.querySelector('#btnLogin')!.addEventListener('click', async () => {
  const email = (document.querySelector('#email') as HTMLInputElement).value;
  const password = (document.querySelector('#pwd') as HTMLInputElement).value;
  try {
    const r = await api('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) });
    token = r.access_token;
    loginOut.textContent = JSON.stringify(r, null, 2);
  } catch (e: any) {
    loginOut.textContent = e.message;
  }
});

document.querySelector('#btnList')!.addEventListener('click', async () => {
  try {
    const r = await api('/tickets');
    out.textContent = JSON.stringify(r, null, 2);
  } catch (e: any) {
    out.textContent = e.message;
  }
});

document.querySelector('#btnSearch')!.addEventListener('click', async () => {
  const q = (document.querySelector('#q') as HTMLInputElement).value;
  try {
    const r = await api(`/tickets/search?q=${encodeURIComponent(q)}`, { method: 'GET', headers: {} });
    out.textContent = JSON.stringify(r, null, 2);
  } catch (e: any) {
    out.textContent = e.message;
  }
});
