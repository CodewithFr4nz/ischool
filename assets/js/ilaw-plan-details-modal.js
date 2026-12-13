(() => {
  const dialog = document.querySelector('[data-ilaw-plan-details-dialog]');
  if (!dialog) return;

  const title = dialog.querySelector('[data-ilaw-plan-details-title]');
  const subtitle = dialog.querySelector('[data-ilaw-plan-details-subtitle]');
  const content = dialog.querySelector('[data-ilaw-plan-details-content]');
  const closeButtons = dialog.querySelectorAll('[data-ilaw-plan-details-close]');

  const readinessLabels = {
    mixed: 'Mixed readiness',
    needs_support: 'Most learners need additional support',
    on_track: 'Most learners are on track for this target',
    ready_to_extend: 'Most learners are ready for extension',
  };
  const targetLabels = {
    support: 'Needs support',
    on_track: 'On track',
    extension: 'Ready for extension',
  };
  const emptyValue = 'Not provided in this plan.';

  const make = (tag, className, value) => {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (value !== undefined && value !== null) element.textContent = String(value);
    return element;
  };

  const asText = (value) => {
    if (Array.isArray(value)) return value.map((item) => String(item ?? '').trim()).filter(Boolean).join(', ');
    if (value === null || value === undefined) return '';
    return String(value).trim();
  };

  const addField = (grid, label, value) => {
    const item = make('div', 'ilaw-plan-details-field');
    item.append(make('dt', '', label));
    item.append(make('dd', '', asText(value) || emptyValue));
    grid.append(item);
  };

  const addSection = (heading, description = '') => {
    const section = make('section', 'ilaw-plan-details-section');
    const header = make('div', 'ilaw-plan-details-section-heading');
    header.append(make('h3', '', heading));
    if (description) header.append(make('p', '', description));
    section.append(header);
    content.append(section);
    return section;
  };

  const addList = (parent, values, fallback = emptyValue) => {
    const cleaned = (Array.isArray(values) ? values : []).map(asText).filter(Boolean);
    if (!cleaned.length) {
      parent.append(make('p', 'ilaw-plan-details-empty', fallback));
      return;
    }
    const list = make('ul', 'ilaw-plan-details-list');
    cleaned.forEach((item) => list.append(make('li', '', item)));
    parent.append(list);
  };

  const buildDetails = (plan) => {
    content.replaceChildren();

    const overview = addSection('Plan overview');
    const overviewGrid = make('dl', 'ilaw-plan-details-grid');
    addField(overviewGrid, 'Lesson-plan format', plan.formatLabel || plan.formatType);
    addField(overviewGrid, 'Teaching framework', plan.framework);
    addField(overviewGrid, 'Subject and grade', [plan.subject, plan.gradeLevel].filter(Boolean).join(' · '));
    addField(overviewGrid, 'Competency', plan.competency || plan.topic);
    addField(overviewGrid, 'Topic', plan.topic);
    addField(overviewGrid, 'Lesson date', plan.lessonDate);
    overview.append(overviewGrid);

    const readiness = addSection('Class readiness for this competency');
    const readinessGrid = make('dl', 'ilaw-plan-details-grid');
    addField(readinessGrid, 'Readiness profile', readinessLabels[plan.readinessProfile] || plan.readinessProfile);
    addField(readinessGrid, 'Learners needing support', plan.readinessNeedsSupport);
    addField(readinessGrid, 'Learners on track', plan.readinessOnTrack);
    addField(readinessGrid, 'Learners ready for extension', plan.readinessExtend);
    readiness.append(readinessGrid);

    const targets = (Array.isArray(plan.readinessTargets) ? plan.readinessTargets : [])
      .map((target) => targetLabels[target] || asText(target)).filter(Boolean);
    const targetWrap = make('div', 'ilaw-plan-details-targets');
    targetWrap.append(make('h4', '', 'Options prepared for'));
    if (targets.length) {
      targets.forEach((target) => targetWrap.append(make('span', 'ilaw-plan-details-chip', target)));
    } else {
      targetWrap.append(make('p', 'ilaw-plan-details-empty', emptyValue));
    }
    readiness.append(targetWrap);
    const evidence = make('div', 'ilaw-plan-details-prose');
    evidence.append(make('h4', '', 'Readiness evidence'));
    evidence.append(make('p', '', asText(plan.readinessEvidence) || emptyValue));
    readiness.append(evidence);

    const classroom = addSection('Classroom context');
    const classroomGrid = make('dl', 'ilaw-plan-details-grid');
    addField(classroomGrid, 'Learning environment', plan.learningEnvironment);
    addField(classroomGrid, 'Available technology', plan.availableTechnology);
    addField(classroomGrid, 'Teaching skills and approaches', plan.teacherSkills);
    addField(classroomGrid, 'Cultural and language context', plan.culturalContext);
    classroom.append(classroomGrid);

    const sessionsSection = addSection('Sessions and assessment');
    const sessions = Array.isArray(plan.sessions) ? plan.sessions : [];
    if (!sessions.length) {
      sessionsSection.append(make('p', 'ilaw-plan-details-empty', 'No session details were saved with this plan.'));
      return;
    }

    const sessionList = make('div', 'ilaw-plan-details-sessions');
    sessions.forEach((session, index) => {
      const card = make('article', 'ilaw-plan-details-session');
      const number = Number(session.number) || index + 1;
      const heading = make('div', 'ilaw-plan-details-session-heading');
      heading.append(make('span', 'ilaw-plan-details-session-number', `Session ${number}`));
      heading.append(make('h4', '', asText(session.title) || `Session ${number}`));
      card.append(heading);

      const sessionGrid = make('dl', 'ilaw-plan-details-grid ilaw-plan-details-grid-compact');
      addField(sessionGrid, 'Duration', session.duration);
      addField(sessionGrid, 'Assessment mode', session.assessmentType);
      card.append(sessionGrid);

      const objectives = make('div', 'ilaw-plan-details-prose');
      objectives.append(make('h4', '', 'Session objectives'));
      addList(objectives, session.objectives);
      card.append(objectives);

      const assessment = make('div', 'ilaw-plan-details-prose');
      assessment.append(make('h4', '', 'Assessment'));
      assessment.append(make('p', '', asText(session.assessment) || emptyValue));
      card.append(assessment);
      sessionList.append(card);
    });
    sessionsSection.append(sessionList);
  };

  document.querySelectorAll('[data-ilaw-plan-row][data-plan-details]').forEach((row) => {
    const actions = row.querySelector('.ilaw-plan-actions');
    if (!actions) return;

    let plan;
    try {
      plan = JSON.parse(row.dataset.planDetails || '{}');
    } catch (error) {
      return;
    }

    const button = make('button', 'button button-quiet ilaw-plan-details-button', 'Plan details');
    button.type = 'button';
    button.setAttribute('aria-haspopup', 'dialog');
    button.addEventListener('click', () => {
      title.textContent = asText(plan.title) || 'Lesson plan details';
      subtitle.textContent = [plan.subject, plan.gradeLevel].filter(Boolean).join(' · ') || 'Saved details for this lesson plan';
      buildDetails(plan);
      if (!dialog.open) dialog.showModal();
      dialog.querySelector('[data-ilaw-plan-details-close]')?.focus();
    });
    actions.prepend(button);
  });

  closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });
})();
