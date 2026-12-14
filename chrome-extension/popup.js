const DEFAULT_APP_URL = 'https://socialhubpost.com';

async function getAppBaseUrl() {
  const { appUrl } = await chrome.storage.local.get('appUrl');
  return (appUrl || DEFAULT_APP_URL).replace(/\/+$/, '');
}

document.addEventListener('DOMContentLoaded', async () => {
  const appUrlInput = document.getElementById('appUrlInput');
  const statusMsg = document.getElementById('statusMsg');

  appUrlInput.value = await getAppBaseUrl();

  document.getElementById('btnSaveUrl').addEventListener('click', async () => {
    const cleaned = (appUrlInput.value || DEFAULT_APP_URL).trim().replace(/\/+$/, '');
    await chrome.storage.local.set({ appUrl: cleaned });
    appUrlInput.value = cleaned;
    statusMsg.textContent = 'Workspace URL saved!';
    setTimeout(() => { statusMsg.textContent = ''; }, 2000);
  });

  document.getElementById('btnSendTab').addEventListener('click', async () => {
    const baseUrl = await getAppBaseUrl();
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
    const params = new URLSearchParams();
    if (tab && tab.title) params.set('caption', tab.title);
    if (tab && tab.url && !tab.url.startsWith('chrome://')) params.set('link', tab.url);

    await chrome.tabs.create({ url: `${baseUrl}/composer?${params.toString()}` });
  });

  document.getElementById('btnShareQueue').addEventListener('click', async () => {
    const baseUrl = await getAppBaseUrl();
    await chrome.tabs.create({ url: `${baseUrl}/posts?status=approved` });
  });

  document.getElementById('btnSocialAccounts').addEventListener('click', async () => {
    const baseUrl = await getAppBaseUrl();
    await chrome.tabs.create({ url: `${baseUrl}/social-accounts` });
  });
});

