(function () {
  'use strict';

  var root = document.getElementById('deped-mascot-helper');
  if (!root || root.dataset.ready === '1') return;
  root.dataset.ready = '1';

  var role = root.dataset.role || 'learner';
  var roleLabel = root.dataset.roleLabel || 'User';
  var launcher = root.querySelector('.deped-mascot-launcher');
  var launcherLabel = root.querySelector('[data-launcher-label]');
  var panel = document.getElementById('deped-mascot-panel');
  var closeButton = root.querySelector('.deped-mascot-close');
  var faqSearch = document.getElementById('deped-mascot-search');
  var faqAskForm = root.querySelector('[data-mascot-faq-form]');
  var faqAskInput = root.querySelector('[data-mascot-faq-input]');
  var aiForm = root.querySelector('[data-mascot-ai-form]');
  var aiInput = root.querySelector('[data-mascot-ai-input]');
  var aiChat = root.querySelector('[data-mascot-chat]');
  var aiStatus = root.querySelector('[data-mascot-ai-status]');
  var aiSendButton = root.querySelector('[data-mascot-ai-send]');
  var aiEnabled = root.dataset.aiEnabled === '1';
  var aiHistory = [];
  var aiBusy = false;
  var questionList = root.querySelector('[data-mascot-questions]');
  var answerText = root.querySelector('[data-mascot-answer-text]');
  var tabButtons = Array.prototype.slice.call(root.querySelectorAll('[data-mascot-tab]'));
  var views = Array.prototype.slice.call(root.querySelectorAll('[data-mascot-view]'));
  var poseTimer = 0;
  var sleepTimer = 0;
  var errorTimer = 0;
  var open = false;
  var activeTourTarget = null;
  var selectedQuestion = -1;
  var tourIndex = -1;
  var tourRunning = false;

  var poses = {
    idle: 'depedmascot-idle.png',
    waving: 'depedmascot-wave.png',
    pointing: 'depedmascot-point.png',
    celebrating: 'depedmascot-celebrate.png',
    confused: 'depedmascot-confused.png',
    thinking: 'depedmascot-thinking.png',
    sad: 'depedmascot-sad.png',
    sleeping: 'depedmascot-sleep.png'
  };
  var sharedFaqs = [
    { q: 'How do I find tools for my role?', a: 'Use the navigation beside your dashboard. The available pages depend on whether you are signed in as a Learner, Teacher, School Head, or Subject Coordinator.' },
    { q: 'Where do I find announcements and messages?', a: 'Learners open Announcements and Messages from the left navigation. Staff use the Announcements and Messages links in the top bar. School Heads manage school-wide notices from Staff announcements.' },
    { q: 'Can Deppy look up or change my school records?', a: 'No. Deppy cannot access or edit learner accounts, scores, attendance, lesson plans, or staff records. For a correction, contact your Teacher or School Head.' },
    { q: 'How do I update my account?', a: 'Open Account settings from the gear button in the top bar to manage the account options available to you.' }
  ];

  var roleFaqs = {
    learner: [
      { q: 'Where can I see my assessment results?', a: 'Open Assessment results in the Learner navigation. It shows the scores recorded for your account; ask your Teacher if a result looks incorrect or is missing.' },
      { q: 'Where can I see my academic grades?', a: 'Open Academic grades in the Learner navigation. This page shows the academic grade records available for your account.' },
      { q: 'How do I check my attendance?', a: 'Open Attendance in the Learner navigation to view attendance recorded by your school. Contact your Teacher about a missing or incorrect entry.' },
      { q: 'Where can I find my subjects?', a: 'Open Subjects to see the learning areas linked to your learner account. If a subject is missing, ask your Teacher to check your class and subject setup.' },
      { q: 'Where do I read announcements or message staff?', a: 'Use Announcements to read updates shared with your class and Messages to contact school staff through the portal.' }
    ],
    teacher: [
      { q: 'How do I set up a class and add learners?', a: 'Open Import SF1 roster to create a class for a grade, section, and school year. Import an SF1 workbook or add a learner, then review the class roster.' },
      { q: 'How do I submit a lesson plan for review?', a: 'Open Lesson plans, complete and save the plan, then submit it with the AI-use declaration and authorship confirmation. It goes to a Subject Coordinator first, then to the School Head after coordinator approval.' },
      { q: 'What if a lesson plan is returned?', a: 'Open the returned plan and read the reviewer note. Revise and resubmit it; it goes through coordinator review again. Plans cannot be edited while they are under review or finally approved.' },
      { q: 'How do I build a TOS or assessment?', a: 'Open Table of Specifications to build a blueprint from finally approved lesson plans. Open Assignments & Projects, then Assessments, to create, save, and publish assessments. Review any AI-drafted questions before using them.' },
      { q: 'Where do I enter class scores and attendance?', a: 'Use Class Record for assessment scores and Attendance to schedule class sessions and record attendance. At the session cutoff, finalization marks any unrecorded roster entries Absent and closes the session.' },
      { q: 'How do I submit my weekly teaching load?', a: 'Open Teacher’s Program, save your weekly schedule, and submit it to the School Head for a separate review. This review does not change lesson-plan status.' },
      { q: 'Where can I prepare learner reports?', a: 'Open SF9 & SF10 from the teacher tools to prepare internal learner progress and permanent-record working copies from saved grades.' }
    ],
    school_head: [
      { q: 'How do I give final approval to a lesson plan?', a: 'Open Lesson plan approvals and review plans sent by a Subject Coordinator. Approve the plan or return it to the Teacher with a note for revision.' },
      { q: 'Where do I review a Teacher’s Program?', a: 'Open Teacher program review. Review the submitted weekly load and approve it or return it with a note. This is separate from lesson-plan approval.' },
      { q: 'Where do I manage staff accounts?', a: 'Open Staff accounts to create Teachers and Subject Coordinators, assign coordinator subjects, view staff and online status, and manage account access.' },
      { q: 'How do I share an update with staff?', a: 'Open Staff announcements to publish a school-wide update for active Teachers and Subject Coordinators.' },
      { q: 'Where are the school budget tools?', a: 'Use Add a budget to set up a budget and funding source, Budget allocation to assign funds to categories, Record an expense to enter spending, and Budget records to review saved budgets and expenses.' }
    ],
    subject_coordinator: [
      { q: 'Which lesson plans appear in my review queue?', a: 'Your queue shows plans waiting for review from your school in the subjects assigned to you. A School Head can assign several subjects to one coordinator or share a subject between coordinators.' },
      { q: 'How do I review or return a lesson plan?', a: 'Open a plan and review its subject, grade, topic, sessions, and AI-use declaration. Approve it to send it to the School Head, or return it to the Teacher with a clear note for revision.' },
      { q: 'Where can I see past review decisions?', a: 'Open Review history from the coordinator navigation to see recorded review activity and notes.' },
      { q: 'Can I edit a Teacher’s lesson plan?', a: 'No. Reviewers record a decision; if a plan needs changes, return it to the Teacher with a note. The Teacher revises and resubmits it.' },
      { q: 'What should I check in the AI-use declaration?', a: 'Review the declaration and authorship confirmation submitted with the plan. They are required for every submission, whether or not AI was used.' }
    ]
  };

  var roleTours = {
    learner: [
      ['Attendance', 'This card shows your attendance rate from the records entered by your school.', 'learner-attendance'],
      ['Assessment results', 'See how many scores are recorded for your learner account. The latest results are available below.', 'learner-results'],
      ['Academic progress', 'This card summarizes your average across subject scores and assessments.', 'learner-progress'],
      ['Announcements', 'Read class updates shared by your teachers here, or open the full announcements page.', 'learner-announcements'],
      ['Quick links', 'Use these shortcuts to open your learning tools, including attendance, grades, and messages.', 'learner-quick-links'],
      ['My subjects', 'Your subjects are the learning areas connected to your learner account.', 'learner-subjects']
    ],
    teacher: [
      ['Lesson plans', 'This card counts the lesson plans you have created for your classes.', 'teacher-lesson-plans'],
      ['Assessments', 'This card shows your quizzes and examinations.', 'teacher-assessments'],
      ['Scores recorded', 'Use this count to track results shared with learners.', 'teacher-scores'],
      ['Attendance today', 'This card summarizes today’s attendance entries.', 'teacher-attendance'],
      ['Class performance', 'Review the weekly view of attendance entries and average recorded scores.', 'teacher-performance'],
      ['Upcoming schedule', 'See saved lesson, assessment, and score dates coming up next.', 'teacher-schedule'],
      ['Recent lesson plans', 'Review the plans you have created and continue with any that need an update.', 'teacher-recent-plans'],
      ['Assessment list', 'Review assessments linked to your learning goals, including due dates and score counts.', 'teacher-assessment-list'],
      ['Recent class activity', 'Recent classroom updates are collected here for a quick check-in.', 'teacher-activity'],
      ['Announcements and reminders', 'Use this reminder panel to keep attendance, assessment scores, and term grades current.', 'teacher-reminders']
    ],
    school_head: [
      ['Budget allocation', 'Review how the school budget is allocated and how much has been used by recorded expenses.', 'school-head-budget'],
    ],
    subject_coordinator: [
      ['Waiting for review', 'This card counts teacher submissions waiting for your coordinator decision.', 'coordinator-waiting'],
      ['Approved for school head', 'These are the plans you approved and sent to the School Head for final review.', 'coordinator-approved'],
      ['Returned for revision', 'This count shows plans you returned to teachers with a revision note.', 'coordinator-returned'],
      ['Completed reviews', 'See the total number of plans you have reviewed.', 'coordinator-completed'],
      ['Review stages', 'Plans move from Teacher submission to Coordinator review, then to the School Head for final approval.', 'coordinator-flow'],
      ['Next action', 'Open the review queue to check the subject and grade, then approve a plan or return it with a note.', 'coordinator-next-action']
    ]
  };

  if (!aiEnabled) {
    aiInput.disabled = true;
    aiSendButton.disabled = true;
    faqAskInput.disabled = true;
    root.querySelector('[data-mascot-faq-ask-button]').disabled = true;
    aiInput.placeholder = 'Gemini AI has not been set up yet.';
    aiStatus.textContent = 'Ask Deppy AI is not configured. A School Head can add a key under Gemini AI settings. FAQs and the dashboard tour are still available.';
  }

  function imagePath(pose) {
    var match = document.querySelector('[data-mascot-image]');
    var base = match ? match.src.slice(0, match.src.lastIndexOf('/') + 1) : '';
    return base + (poses[pose] || poses.idle);
  }

  function setPose(pose) {
    var name = poses[pose] ? pose : 'idle';
    root.dataset.pose = name;
    Array.prototype.forEach.call(root.querySelectorAll('[data-mascot-image]'), function (image) {
      var nextSource = imagePath(name);
      if (image.getAttribute('src') !== nextSource) image.src = nextSource;
    });
  }

  function clearTourHighlight() {
    if (activeTourTarget) activeTourTarget.classList.remove('deped-mascot-tour-highlight');
    activeTourTarget = null;
  }

  function setTab(name) {
    panel.classList.toggle('deped-mascot-panel-ai', name === 'ai');
    tabButtons.forEach(function (button) {
      var selected = button.dataset.mascotTab === name;
      button.setAttribute('aria-selected', selected ? 'true' : 'false');
      button.tabIndex = selected ? 0 : -1;
    });
    views.forEach(function (view) { view.hidden = view.dataset.mascotView !== name; });
    if (name === 'tour') {
      setPose('pointing');
      if (tourIndex < 0) renderTourStart();
    } else if (name === 'ai') {
      clearTourHighlight();
      if (open) setPose('pointing');
      window.setTimeout(function () {
        var aiView = root.querySelector('[data-mascot-view="ai"]');
        if (open && aiView && !aiView.hidden) aiInput.focus();
      }, 0);
    } else {
      clearTourHighlight();
      if (open) setPose('pointing');
    }
  }

  function openPanel() {
    open = true;
    root.dataset.open = '1';
    panel.hidden = false;
    launcher.setAttribute('aria-expanded', 'true');
    launcher.setAttribute('aria-label', 'Close Deppy');
    if (launcherLabel) launcherLabel.textContent = 'Close Deppy';
    setPose('waving');
    window.clearTimeout(poseTimer);
    poseTimer = window.setTimeout(function () { if (open) setPose('pointing'); }, 1100);
    window.clearTimeout(sleepTimer);
    window.setTimeout(function () { if (faqSearch) faqSearch.focus(); }, 0);
  }

  function closePanel(returnFocus) {
    open = false;
    root.dataset.open = '0';
    panel.hidden = true;
    launcher.setAttribute('aria-expanded', 'false');
    launcher.setAttribute('aria-label', 'Need help? Open Deppy');
    if (launcherLabel) launcherLabel.textContent = 'Need Help?';
    clearTourHighlight();
    tourRunning = false;
    scheduleSleep();
    setPose('idle');
    if (returnFocus) launcher.focus();
  }

  function scheduleSleep() {
    window.clearTimeout(sleepTimer);
    if (open || document.hidden) return;
    sleepTimer = window.setTimeout(function () { if (!open && !document.hidden) setPose('sleeping'); }, 180000);
  }

  function markActive() {
    if (open) return;
    if (root.dataset.pose === 'sleeping') setPose('idle');
    scheduleSleep();
  }

  function allFaqs() { return (roleFaqs[role] || []).concat(sharedFaqs); }

  function renderQuestions() {
    var query = (faqSearch.value || '').trim().toLowerCase();
    var matches = allFaqs().filter(function (item) { return !query || item.q.toLowerCase().indexOf(query) !== -1 || item.a.toLowerCase().indexOf(query) !== -1; });
    questionList.replaceChildren();
    selectedQuestion = -1;
    answerText.textContent = matches.length ? 'Choose a question to see a quick answer, or ask Deppy below.' : (aiEnabled ? 'No matching FAQ found. Ask Deppy in Cebuano, English, or Filipino/Tagalog below.' : 'No matching FAQ found. Ask your system administrator to enable Ask Deppy AI.');
    matches.forEach(function (item) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'deped-mascot-question';
      button.textContent = item.q;
      button.addEventListener('click', function () {
        selectedQuestion = allFaqs().indexOf(item);
        answerText.textContent = item.a;
        setPose('pointing');
      });
      questionList.appendChild(button);
    });
  }

  function appendChatMessage(kind, text) {
    var message = document.createElement('div');
    message.className = 'deped-mascot-chat-message ' + kind;
    message.textContent = text;
    aiChat.appendChild(message);
    aiChat.scrollTop = aiChat.scrollHeight;
    return message;
  }

  function submitAiQuestion(event) {
    event.preventDefault();
    if (!aiEnabled) {
      aiStatus.textContent = 'Ask Deppy AI is not configured. A School Head can add a key under Gemini AI settings. FAQs and the dashboard tour are still available.';
      return;
    }
    if (aiBusy) return;
    var question = (aiInput.value || '').trim();
    if (!question) return;
    aiBusy = true;
    aiStatus.textContent = '';
    appendChatMessage('user', question);
    aiHistory.push({ role: 'user', text: question });
    if (aiHistory.length > 8) aiHistory = aiHistory.slice(-8);
    aiInput.value = '';
    aiInput.disabled = true;
    var send = root.querySelector('[data-mascot-ai-send]');
    send.disabled = true;
    send.textContent = 'Thinking…';
    var pending = appendChatMessage('assistant pending', 'Deppy is preparing a reply…');
    setPose('thinking');
    var body = new FormData();
    body.set('_csrf', root.dataset.csrf || '');
    body.set('_tab', root.dataset.tabId || '');
    body.set('messages', JSON.stringify(aiHistory.slice(-6)));
    fetch(root.dataset.aiUrl, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (response) {
      return response.json();
    }).then(function (result) {
      pending.remove();
      if (!result.ok) throw new Error(result.error || 'Deppy could not answer right now.');
      var answer = String(result.answer || '').trim();
      if (!answer) throw new Error('Deppy returned an empty reply. Please try again.');
      appendChatMessage('assistant', answer);
      aiHistory.push({ role: 'assistant', text: answer });
      if (aiHistory.length > 8) aiHistory = aiHistory.slice(-8);
      showCelebration();
    }).catch(function (error) {
      pending.remove();
      aiStatus.textContent = error.message || 'Deppy is unavailable right now. You can still use FAQs and the dashboard tour.';
      appendChatMessage('assistant', 'I couldn’t answer that just now. Please try again, or use the FAQs and dashboard tour.');
      showSad();
    }).then(function () {
      aiBusy = false;
      aiInput.disabled = false;
      send.disabled = false;
      send.textContent = 'Send question';
      if (open && root.querySelector('[data-mascot-view="ai"]:not([hidden])')) aiInput.focus();
    });
  }

  function submitFaqQuestion(event) {
    event.preventDefault();
    if (!aiEnabled) {
      setTab('ai');
      aiStatus.textContent = 'Ask Deppy AI is not configured. A School Head can add a key under Gemini AI settings. FAQs and the dashboard tour are still available.';
      return;
    }
    var question = (faqAskInput.value || '').trim();
    if (!question || aiBusy) return;
    faqAskInput.value = '';
    setTab('ai');
    aiInput.value = question;
    aiForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
  }

  function currentTour() {
    return roleTours[role] || roleTours.learner;
  }

  function renderTourStart() {
    tourIndex = -1;
    tourRunning = false;
    clearTourHighlight();
    root.querySelector('[data-tour-count]').textContent = roleLabel + ' dashboard tour';
    root.querySelector('[data-tour-title]').textContent = 'Welcome to your dashboard';
    root.querySelector('[data-tour-copy]').textContent = 'Take a short tour of the tools available to your role.';
    root.querySelector('[data-tour-back]').disabled = true;
    root.querySelector('[data-tour-next]').textContent = 'Start tour';
    root.querySelector('[data-tour-close]').hidden = true;
  }

  function renderTourStep() {
    var steps = currentTour();
    var step = steps[tourIndex];
    if (!step) return renderTourStart();
    tourRunning = true;
    root.querySelector('[data-tour-count]').textContent = 'Step ' + (tourIndex + 1) + ' of ' + steps.length;
    root.querySelector('[data-tour-title]').textContent = step[0];
    root.querySelector('[data-tour-copy]').textContent = step[1];
    root.querySelector('[data-tour-back]').disabled = tourIndex === 0;
    root.querySelector('[data-tour-next]').textContent = tourIndex === steps.length - 1 ? 'Finish tour' : 'Next';
    root.querySelector('[data-tour-close]').hidden = false;
    clearTourHighlight();
    if (step[2]) {
      var targets = document.querySelectorAll('[data-mascot-tour="' + step[2] + '"]');
      var target = Array.prototype.find.call(targets, function (candidate) {
        return !root.contains(candidate) && candidate.getClientRects().length > 0;
      });
      if (target) {
        activeTourTarget = target;
        target.classList.add('deped-mascot-tour-highlight');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }
    setPose('pointing');
  }

  function finishTour() {
    tourRunning = false;
    renderTourStart();
    if (open) showCelebration();
  }

  function showConfused() {
    window.clearTimeout(errorTimer);
    window.clearTimeout(poseTimer);
    setPose('confused');
    errorTimer = window.setTimeout(function () {
      setPose(open ? 'pointing' : 'idle');
      if (!open) scheduleSleep();
    }, 3200);
  }

  function showSad() {
    window.clearTimeout(sleepTimer);
    window.clearTimeout(poseTimer);
    setPose('sad');
    poseTimer = window.setTimeout(function () {
      setPose(open ? 'pointing' : 'idle');
      if (!open) scheduleSleep();
    }, 2600);
  }

  function showCelebration() {
    window.clearTimeout(sleepTimer);
    setPose('celebrating');
    window.clearTimeout(poseTimer);
    poseTimer = window.setTimeout(function () {
      if (!open) { setPose('idle'); scheduleSleep(); }
      else setPose('pointing');
    }, 2600);
  }

  launcher.addEventListener('click', function () { if (open) closePanel(false); else openPanel(); });
  closeButton.addEventListener('click', function () { closePanel(true); });
  tabButtons.forEach(function (button) { button.addEventListener('click', function () { setTab(button.dataset.mascotTab); }); });
  faqSearch.addEventListener('input', renderQuestions);
  faqAskForm.addEventListener('submit', submitFaqQuestion);
  aiForm.addEventListener('submit', submitAiQuestion);
  root.querySelector('[data-tour-next]').addEventListener('click', function () {
    var steps = currentTour();
    if (tourIndex >= steps.length - 1) return finishTour();
    tourIndex += 1;
    renderTourStep();
  });
  root.querySelector('[data-tour-back]').addEventListener('click', function () {
    if (tourIndex <= 0) return;
    tourIndex -= 1;
    renderTourStep();
  });
  root.querySelector('[data-tour-close]').addEventListener('click', finishTour);
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && open) closePanel(true);
  });

  ['pointerdown', 'keydown', 'touchstart', 'scroll'].forEach(function (eventName) {
    document.addEventListener(eventName, markActive, { passive: true });
  });
  window.addEventListener('application:submitted', showCelebration);
  window.addEventListener('workflow:submission-saved', showCelebration);
  window.addEventListener('deped:action-success', showCelebration);
  window.addEventListener('deped:action-error', showConfused);
  window.addEventListener('offline', showConfused);
  window.addEventListener('online', function () { if (!open) setPose('waving'); window.setTimeout(function () { if (!open) setPose('idle'); }, 1800); });
  document.addEventListener('invalid', function () { showConfused(); }, true);
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { window.clearTimeout(sleepTimer); setPose('sleeping'); }
    else scheduleSleep();
  });

  var errorSelectors = '.report-form-message.is-error, .app-notice.is-error, .task-page-notice.is-error, .task-detail-notice.is-error, .workflow-message.error, [role="alert"], .flash.err';
  var observer = new MutationObserver(function (records) {
    var hasError = records.some(function (record) {
      var node = record.target.nodeType === 1 ? record.target : record.target.parentElement;
      return !!(node && !root.contains(node) && (node.matches(errorSelectors) || node.closest(errorSelectors)));
    });
    if (hasError) showConfused();
  });
  observer.observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class', 'hidden'] });

  renderQuestions();
  setPose('waving');
  poseTimer = window.setTimeout(function () { if (!open) setPose('idle'); }, 2800);
  scheduleSleep();
})();
