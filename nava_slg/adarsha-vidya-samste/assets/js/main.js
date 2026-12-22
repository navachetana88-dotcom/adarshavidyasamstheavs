(() => {
  const isLiveServer = location.port === '5500' &&
    (location.hostname === '127.0.0.1' || location.hostname === 'localhost');
  const resolveApiEndpoint = endpoint => {
    if (!isLiveServer) return endpoint;
    const path = endpoint.replace(/^(?:\.\.\/)+/, '').replace(/^\/+/, '');
    return `${location.protocol}//${location.hostname}:8081/${path}`;
  };
  const toggle = document.querySelector('.nav-toggle');
  const nav = document.querySelector('.nav-links');
  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(open));
    });
  }
  if (nav) {
    const currentUrl = new URL(location.href);
    const normalizePath = pathname => {
      const path = pathname.replace(/\/+$/, '') || '/';
      return path.endsWith('/index.html') ? path.slice(0, -'/index.html'.length) || '/' : path;
    };
    const matchingLinks = [...nav.querySelectorAll('a[href]')].filter(link => {
      const linkUrl = new URL(link.href, currentUrl);
      return linkUrl.origin === currentUrl.origin &&
        normalizePath(linkUrl.pathname) === normalizePath(currentUrl.pathname);
    });
    const currentLink = matchingLinks.find(link => !link.closest('.dropdown')) || matchingLinks[0];
    if (currentLink) {
      currentLink.setAttribute('aria-current', 'page');
      currentLink.closest('details')?.classList.add('current-page');
    }
  }
  const tickerTrack = document.querySelector('.ticker-track');
  if (tickerTrack) {
    const tickerGroup = document.createElement('div');
    tickerGroup.className = 'ticker-group';
    [...tickerTrack.children].forEach(item => tickerGroup.append(item));
    const repeatedGroup = tickerGroup.cloneNode(true);
    repeatedGroup.setAttribute('aria-hidden', 'true');
    tickerTrack.replaceChildren(tickerGroup, repeatedGroup);
  }
  const activitiesList = document.querySelector('[data-activities]');
  if (activitiesList) {
    const renderActivities = async () => {
      try {
        const endpoint = resolveApiEndpoint(activitiesList.dataset.activitiesEndpoint || 'api/gallery');
        const response = await fetch(endpoint);
        if (!response.ok) throw new Error('Unable to load activities.');
        const photos = await response.json();
        if (!Array.isArray(photos)) throw new Error('Invalid activities response.');
        activitiesList.replaceChildren();
        if (!photos.length) {
          const empty = document.createElement('p');
          empty.className = 'form-note';
          empty.textContent = 'Photos and details added by an administrator will appear here.';
          activitiesList.append(empty);
          return;
        }
        photos.forEach(photo => {
          const figure = document.createElement('figure');
          figure.className = 'activity-card';
          const image = document.createElement('img');
          image.src = photo.imagePath;
          image.alt = photo.altText || photo.title;
          image.loading = 'lazy';
          figure.append(image);

          const caption = document.createElement('figcaption');
          const title = document.createElement('h3');
          title.textContent = photo.title;
          caption.append(title);
          if (photo.eventDate) {
            const date = document.createElement('time');
            date.dateTime = photo.eventDate;
            date.textContent = photo.eventDate;
            caption.append(date);
          }
          if (photo.description) {
            const description = document.createElement('p');
            description.textContent = photo.description;
            caption.append(description);
          }
          figure.append(caption);
          activitiesList.append(figure);
        });
      } catch (error) {
        console.error(error);
        const unavailable = document.createElement('p');
        unavailable.className = 'form-note';
        unavailable.textContent = 'Activities are temporarily unavailable.';
        activitiesList.replaceChildren(unavailable);
      }
    };
    renderActivities();
  }
  const managementTeam = document.querySelector('[data-management-team]');
  if (managementTeam) {
    const renderManagementTeam = async () => {
      try {
        const response = await fetch(resolveApiEndpoint('api/management'));
        if (!response.ok) throw new Error('Unable to load management profiles.');
        const profiles = await response.json();
        if (!Array.isArray(profiles)) throw new Error('Invalid management profiles response.');
        managementTeam.replaceChildren();
        if (!profiles.length) {
          const empty = document.createElement('p');
          empty.className = 'form-note';
          empty.textContent = 'Management profiles will appear here when added by an administrator.';
          managementTeam.append(empty);
          return;
        }
        profiles.forEach(profile => {
          const card = document.createElement('figure');
          card.className = 'management-card';
          const image = document.createElement('img');
          image.src = profile.imagePath;
          image.alt = `${profile.name} - ${profile.designation}`;
          image.loading = 'lazy';
          const caption = document.createElement('figcaption');
          const name = document.createElement('h3');
          name.textContent = profile.name;
          const designation = document.createElement('p');
          designation.textContent = profile.designation;
          caption.append(name, designation);
          card.append(image, caption);
          managementTeam.append(card);
        });
      } catch (error) {
        console.error(error);
        const unavailable = document.createElement('p');
        unavailable.className = 'form-note';
        unavailable.textContent = 'Management profiles are temporarily unavailable.';
        managementTeam.replaceChildren(unavailable);
      }
    };
    renderManagementTeam();
  }
  document.querySelectorAll('[data-year]').forEach(el => el.textContent = new Date().getFullYear());
  const coursesByInstitution = {
    'Navachethana Convent': [
      'Play Group', 'LKG', 'UKG', 'Class 1', 'Class 2', 'Class 3', 'Class 4',
      'Class 5', 'Class 6', 'Class 7', 'Class 8', 'Class 9', 'Class 10'
    ],
    'SLG PU College': [
      '1st PUC Science', '1st PUC Commerce', '2nd PUC Science', '2nd PUC Commerce'
    ]
  };
  document.querySelectorAll('form[data-admission-form]').forEach(form => {
    const institution = form.querySelector('[name="institution"]');
    const course = form.querySelector('[name="course"]');
    if (institution && course) {
      const percentageInput = form.querySelector('[name="sslcPercentage"]');
      const percentageField = percentageInput?.closest('.field');
      const percentageLabel = percentageField?.querySelector('label');
      const subjectCombination = form.querySelector('[name="subjectCombination"]');
      const subjectCombinationField = subjectCombination?.closest('.field');
      const mediumOfInstruction = form.querySelector('[name="mediumOfInstruction"]');
      const mediumField = mediumOfInstruction?.closest('.field');
      const updateCourseDetails = () => {
        const isPuc = institution.value === 'SLG PU College';
        const combinations = course.value.endsWith('Science')
          ? ['PCMB', 'PCMC']
          : course.value.endsWith('Commerce') ? ['EBAS', 'EBAC'] : [];
        if (subjectCombination && subjectCombinationField) {
          subjectCombination.replaceChildren(new Option('Choose a subject combination', ''));
          combinations.forEach(value => subjectCombination.add(new Option(value, value)));
          subjectCombinationField.classList.toggle('hidden', combinations.length === 0);
          subjectCombination.required = combinations.length > 0;
          subjectCombination.disabled = combinations.length === 0;
        }
        if (mediumOfInstruction && mediumField) {
          mediumField.classList.toggle('hidden', !isPuc);
          mediumOfInstruction.required = isPuc;
          mediumOfInstruction.disabled = !isPuc;
          if (!isPuc) mediumOfInstruction.value = '';
        }
      };
      const updateCourses = () => {
        const courses = coursesByInstitution[institution.value] || [];
        course.replaceChildren(new Option('Choose a class or course', ''));
        courses.forEach(value => course.add(new Option(value, value)));
        course.disabled = courses.length === 0;
        const requiresPercentage = institution.value === 'SLG PU College';
        if (percentageInput && percentageField) {
          percentageField.classList.toggle('hidden', !requiresPercentage);
          percentageInput.required = requiresPercentage;
          if (!requiresPercentage) percentageInput.value = '';
          if (percentageLabel) percentageLabel.textContent = requiresPercentage ? '10th / SSLC percentage *' : '10th / SSLC percentage';
        }
        updateCourseDetails();
      };
      institution.addEventListener('change', updateCourses);
      course.addEventListener('change', updateCourseDetails);
      form.addEventListener('reset', () => window.setTimeout(updateCourses, 0));
      updateCourses();
    }
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const status = form.closest('.form-card')?.querySelector('.form-status');
      if (!form.reportValidity()) return;
      const payload = Object.fromEntries(new FormData(form).entries());
      payload.privacyConsent = form.querySelector('[name="privacyConsent"]')?.checked ? 'true' : 'false';
      const configuredEndpoint = form.dataset.endpoint || 'api/admissions';
      const isSubsite = /\/(navachethana|slg-pu-college)\//.test(location.pathname);
      const localEndpoint = configuredEndpoint.startsWith('/') ? configuredEndpoint : (isSubsite ? '../' : '') + configuredEndpoint;
      const endpoint = resolveApiEndpoint(localEndpoint);
      if (status) { status.className = 'notice'; status.textContent = 'Submitting your enquiry…'; status.style.display='block'; }
      try {
        const response = await fetch(endpoint, {method:'POST',headers:{'Content-Type':'application/json; charset=UTF-8'},body:JSON.stringify(payload)});
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'Unable to submit. Please try again or contact the institution.');
        if (data.detailsSaved !== true) throw new Error('The admissions system is not ready to save the required details yet. Please contact the office before retrying.');
        if (status) { status.className='notice success'; status.textContent = `Thank you! Your enquiry was received. Reference: ${data.reference || 'Submitted'}`; }
        form.reset();
        window.alert('Submitted successfully!');
      } catch (err) {
        if (status) { status.className='notice error'; status.textContent = err.message + ' If the backend is not configured yet, run the PHP application and database setup in README.md.'; }
      }
    });
  });
})();
