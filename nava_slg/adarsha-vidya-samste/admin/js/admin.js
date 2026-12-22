const isLiveServer = location.port === '5500' &&
  (location.hostname === '127.0.0.1' || location.hostname === 'localhost');
const apiOrigin = isLiveServer ? `${location.protocol}//${location.hostname}:8081` : '';
const api = path => isLiveServer ? `${apiOrigin}/api/${path}` : `../api/${path}`;
const apiFetch = (url, options = {}) => fetch(url, {...options, credentials:'include'});
async function responseJson(response) {
  const body = await response.text();
  if (!body.trim()) {
    throw new Error(`Backend returned an empty response (HTTP ${response.status}). Verify that /api/login reaches the PHP API.`);
  }
  try {
    return JSON.parse(body);
  } catch {
    throw new Error(`Backend returned invalid JSON (HTTP ${response.status}). Verify the PHP API deployment.`);
  }
}
const loginForm = document.querySelector('#login-form');
if (loginForm) loginForm.addEventListener('submit', async e => {
  e.preventDefault();
  const status = document.querySelector('#login-status');
  try {
    const response = await apiFetch(api('login'), {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(loginForm)))});
    const data = await responseJson(response);
    if (!response.ok) throw new Error(data.message || 'Login failed');
    location.href = 'dashboard.html';
  } catch (err) { status.textContent = err.message; }
});
const recoveryPanel = document.querySelector('#recovery-panel');
const recoveryRequestForm = document.querySelector('#recovery-request-form');
const recoveryConfirmForm = document.querySelector('#recovery-confirm-form');
const loginStatus = document.querySelector('#login-status');
document.querySelector('#show-recovery')?.addEventListener('click', () => {
  recoveryPanel.hidden = false;
  document.querySelector('#login-form').hidden = true;
  document.querySelector('#show-recovery').hidden = true;
  loginStatus.textContent = '';
});
document.querySelector('#back-to-login')?.addEventListener('click', () => {
  recoveryPanel.hidden = true;
  document.querySelector('#login-form').hidden = false;
  document.querySelector('#show-recovery').hidden = false;
  recoveryRequestForm.reset();
  recoveryConfirmForm.reset();
  recoveryConfirmForm.hidden = true;
  loginStatus.textContent = '';
});
recoveryRequestForm?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const values = Object.fromEntries(new FormData(recoveryRequestForm));
    const response = await apiFetch(api('password-reset/request'), {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body:JSON.stringify(values)
    });
    const result = await responseJson(response);
    if (!response.ok) throw new Error(result.message || 'Could not request a reset code.');
    recoveryConfirmForm.elements.username.value = values.username;
    recoveryConfirmForm.hidden = false;
    loginStatus.textContent = result.message;
  } catch (error) {
    loginStatus.textContent = error.message;
  }
});
recoveryConfirmForm?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const response = await apiFetch(api('password-reset/confirm'), {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body:JSON.stringify(Object.fromEntries(new FormData(recoveryConfirmForm)))
    });
    const result = await responseJson(response);
    if (!response.ok) throw new Error(result.message || 'Could not change the password.');
    recoveryConfirmForm.reset();
    recoveryConfirmForm.hidden = true;
    recoveryRequestForm.hidden = true;
    loginStatus.textContent = result.message;
  } catch (error) {
    loginStatus.textContent = error.message;
  }
});
const tbody = document.querySelector('#enquiries');
async function loadEnquiries() {
  if (!tbody) return;
  const status = document.querySelector('#dashboard-status');
  try {
    const res = await apiFetch(api('admin/enquiries'));
    if (res.status === 401 || res.status === 403) { location.href='index.html'; return; }
    if (!res.ok) throw new Error('Unable to load enquiries');
    const rows = await res.json();
    const query = (document.querySelector('#search')?.value || '').toLowerCase();
    const filter = document.querySelector('#filter')?.value || '';
    const filtered = rows.filter(r => (!filter || r.status === filter) && JSON.stringify(r).toLowerCase().includes(query));
    tbody.replaceChildren();
    if (!filtered.length) { tbody.innerHTML='<tr><td colspan="7">No matching enquiries.</td></tr>'; return; }
    filtered.forEach(r => {
      const tr = document.createElement('tr');
      const courseDetails = [r.subjectCombination,r.mediumOfInstruction].filter(Boolean).join(' / ');
      const values = [r.reference,r.studentName,`${r.institution} / ${r.course}${courseDetails ? ` / ${courseDetails}` : ''}`,r.mobile,r.createdAt];
      values.forEach(v => { const td=document.createElement('td'); td.textContent=v ?? ''; tr.append(td); });
      const st=document.createElement('td'); const select=document.createElement('select');
      ['NEW','CONTACTED','ADMITTED','CLOSED'].forEach(s=>{const o=document.createElement('option');o.value=s;o.textContent=s;o.selected=s===r.status;select.append(o);});st.append(select);tr.append(st);
      const act=document.createElement('td');const b=document.createElement('button');b.textContent='Save';b.addEventListener('click',async()=>{const out=await apiFetch(api('admin/enquiries'),{method:'PATCH',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:r.id,status:select.value})});if(!out.ok){status.textContent='Could not update status.';return;}status.textContent='Status updated.';});act.append(b);tr.append(act);tbody.append(tr);
    });
  } catch(err) { if(status) status.textContent=err.message+' — confirm backend configuration.'; }
}
if (tbody) { document.querySelector('#refresh')?.addEventListener('click',loadEnquiries);document.querySelector('#search')?.addEventListener('input',loadEnquiries);document.querySelector('#filter')?.addEventListener('change',loadEnquiries);loadEnquiries(); }
document.querySelector('#logout')?.addEventListener('click',async()=>{await apiFetch(api('logout'),{method:'POST'});location.href='index.html';});
document.querySelector('#announcement-form')?.addEventListener('submit',async e=>{e.preventDefault();const form=e.currentTarget;const res=await apiFetch(api('announcements'),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(form)))});document.querySelector('#dashboard-status').textContent=res.ok?'Announcement saved.':'Could not save announcement.';if(res.ok){form.reset();window.alert('Submitted successfully!');}});
const exportLink = document.querySelector('.toolbar a[href*="/api/admin/enquiries"]');
if (exportLink && isLiveServer) exportLink.href = api('admin/enquiries?format=csv');
function configureGalleryManager(category, formId, itemsId, statusId) {
  const form = document.querySelector(`#${formId}`);
  const items = document.querySelector(`#${itemsId}`);
  const status = document.querySelector(`#${statusId}`);
  if (!form || !items || !status) return;

  const sectionName = category === 'campus' ? 'Campus Gallery' : 'Activities and Celebrations';
  const collectionEndpoint = api(`gallery?category=${encodeURIComponent(category)}`);

  async function loadPhotos() {
    try {
      const response = await apiFetch(collectionEndpoint);
      if (response.status === 401 || response.status === 403) { location.href='index.html'; return; }
      if (!response.ok) throw new Error(`Unable to load ${sectionName.toLowerCase()} photos.`);
      const photos = await response.json();
      if (!Array.isArray(photos)) throw new Error(`Invalid ${sectionName.toLowerCase()} response.`);
      items.replaceChildren();
      if (!photos.length) {
        const empty = document.createElement('p');
        empty.textContent = `No ${sectionName.toLowerCase()} photos have been added yet.`;
        items.append(empty);
        return;
      }

      photos.forEach(photo => {
        const card = document.createElement('figure');
        card.className = 'gallery-admin-card';
        const image = document.createElement('img');
        image.src = photo.imagePath;
        image.alt = photo.altText || photo.title;
        image.loading = 'lazy';
        const caption = document.createElement('figcaption');
        const title = document.createElement('h3');
        title.textContent = photo.title;
        caption.append(title);
        if (photo.description) {
          const description = document.createElement('p');
          description.textContent = photo.description;
          caption.append(description);
        }
        if (photo.eventDate) {
          const date = document.createElement('p');
          date.textContent = photo.eventDate;
          caption.append(date);
        }
        const deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'gallery-delete-button';
        deleteButton.textContent = 'Delete photo';
        deleteButton.addEventListener('click', async () => {
          if (!window.confirm(`Delete "${photo.title}" from ${sectionName}?`)) return;
          deleteButton.disabled = true;
          status.textContent = 'Deleting photo…';
          try {
            const resultResponse = await apiFetch(api(`gallery/${category}/${photo.id}`), {
              method:'DELETE'
            });
            const result = await resultResponse.json().catch(() => ({}));
            if (resultResponse.status === 401 || resultResponse.status === 403) {
              location.href='index.html';
              return;
            }
            if (result.removed) await loadPhotos();
            if (!resultResponse.ok) throw new Error(result.message || 'Could not delete photo.');
            await loadPhotos();
            status.textContent = `${sectionName} photo deleted.`;
          } catch (error) {
            status.textContent = error.message;
          } finally {
            deleteButton.disabled = false;
          }
        });
        caption.append(deleteButton);
        card.append(image, caption);
        items.append(card);
      });
    } catch (error) {
      status.textContent = error.message;
    }
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    status.textContent = `Adding photo to ${sectionName}…`;
    try {
      const response = await apiFetch(api('gallery'), {
        method:'POST',
        body:new FormData(form)
      });
      const result = await response.json();
      if (response.status === 401 || response.status === 403) { location.href='index.html'; return; }
      if (!response.ok) throw new Error(result.message || 'Could not upload photo.');
      form.reset();
      status.textContent = `Photo added to ${sectionName}.`;
      window.alert('Submitted successfully!');
      await loadPhotos();
    } catch (error) {
      status.textContent = error.message;
    } finally {
      button.disabled = false;
    }
  });

  loadPhotos();
}

configureGalleryManager('campus', 'campus-photo-form', 'campus-photo-items', 'campus-photo-status');
configureGalleryManager('activities', 'activity-photo-form', 'activity-items', 'activity-status');
const managementForm = document.querySelector('#management-form');
const managementItems = document.querySelector('#management-items');
const managementStatus = document.querySelector('#management-status');

async function loadManagementProfiles() {
  if (!managementItems) return;
  try {
    const response = await apiFetch(api('management'));
    if (response.status === 401 || response.status === 403) { location.href='index.html'; return; }
    if (!response.ok) throw new Error('Unable to load management profiles.');
    const profiles = await response.json();
    if (!Array.isArray(profiles)) throw new Error('Invalid management profiles response.');
    managementItems.replaceChildren();
    if (!profiles.length) {
      const empty = document.createElement('p');
      empty.textContent = 'No management profiles have been added yet.';
      managementItems.append(empty);
      return;
    }
    profiles.forEach(profile => {
      const card = document.createElement('figure');
      card.className = 'gallery-admin-card';
      const image = document.createElement('img');
      image.src = profile.imagePath;
      image.alt = `${profile.name} - ${profile.designation}`;
      image.loading = 'lazy';
      const caption = document.createElement('figcaption');
      const name = document.createElement('h3');
      name.textContent = profile.name;
      const designation = document.createElement('p');
      designation.textContent = profile.designation;
      const deleteButton = document.createElement('button');
      deleteButton.type = 'button';
      deleteButton.className = 'gallery-delete-button';
      deleteButton.textContent = 'Remove profile';
      deleteButton.addEventListener('click', async () => {
        if (!window.confirm(`Remove ${profile.name} from the management section?`)) return;
        deleteButton.disabled = true;
        managementStatus.textContent = 'Removing profile…';
        try {
          const resultResponse = await apiFetch(api(`management/${profile.id}`), {
            method:'DELETE'
          });
          const result = await resultResponse.json().catch(() => ({}));
          if (resultResponse.status === 401 || resultResponse.status === 403) {
            location.href='index.html';
            return;
          }
          if (result.removed) await loadManagementProfiles();
          if (!resultResponse.ok) throw new Error(result.message || 'Could not remove profile.');
          await loadManagementProfiles();
          managementStatus.textContent = 'Management profile removed.';
        } catch (error) {
          managementStatus.textContent = error.message;
        } finally {
          deleteButton.disabled = false;
        }
      });
      caption.append(name, designation, deleteButton);
      card.append(image, caption);
      managementItems.append(card);
    });
  } catch (error) {
    managementStatus.textContent = error.message;
  }
}

if (managementItems) loadManagementProfiles();
if (managementForm) {
  managementForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = managementForm.querySelector('button[type="submit"]');
    button.disabled = true;
    managementStatus.textContent = 'Adding management profile…';
    try {
      const response = await apiFetch(api('management'), {
        method:'POST',
        body:new FormData(managementForm)
      });
      const result = await response.json().catch(() => ({}));
      if (response.status === 401 || response.status === 403) { location.href='index.html'; return; }
      if (!response.ok) throw new Error(result.message || 'Could not add management profile.');
      managementForm.reset();
      managementStatus.textContent = 'Management profile added.';
      window.alert('Submitted successfully!');
      await loadManagementProfiles();
    } catch (error) {
      managementStatus.textContent = error.message;
    } finally {
      button.disabled = false;
    }
  });
}
