const DEFAULT_APP_URL = 'https://socialhubpost.com';

async function getAppBaseUrl() {
  const { appUrl } = await chrome.storage.local.get('appUrl');
  return (appUrl || DEFAULT_APP_URL).replace(/\/+$/, '');
}

chrome.runtime.onInstalled.addListener(() => {
  chrome.contextMenus.create({
    id: 'socialhubpost-send-selection',
    title: 'Schedule Selection in SocialHubPost',
    contexts: ['selection']
  });

  chrome.contextMenus.create({
    id: 'socialhubpost-send-page',
    title: 'Schedule Page Link in SocialHubPost',
    contexts: ['page', 'link']
  });

  chrome.contextMenus.create({
    id: 'socialhubpost-send-image',
    title: 'Share Image via SocialHubPost',
    contexts: ['image']
  });
});

chrome.contextMenus.onClicked.addListener(async (info, tab) => {
  const baseUrl = await getAppBaseUrl();
  const params = new URLSearchParams();

  if (info.menuItemId === 'socialhubpost-send-selection' && info.selectionText) {
    params.set('caption', info.selectionText.trim());
    if (tab && tab.url) {
      params.set('link', tab.url);
    }
  } else if (info.menuItemId === 'socialhubpost-send-image' && info.srcUrl) {
    params.set('link', info.srcUrl);
    if (tab && tab.title) {
      params.set('caption', tab.title);
    }
  } else {
    const targetLink = info.linkUrl || (tab ? tab.url : '');
    if (targetLink) {
      params.set('link', targetLink);
    }
    if (tab && tab.title) {
      params.set('caption', tab.title);
    }
  }

  await chrome.tabs.create({
    url: `${baseUrl}/composer?${params.toString()}`
  });
});

