window.iSchoolGuided = (() => {
  const phases = {
    "4A's": [0, 1, 2, 3],
    'Direct Instruction Model': [2, 0, 3, 4],
    'Differentiated Instruction': [1, 0, 3, 4],
    'Inquiry-Based Learning': [1, 0, 2, 4],
    '5Es': [1, 0, 2, 3, 4],
  };

  function lesson({ meta, sessions }) {
    const fil = meta.language.startsWith('Filipino');
    const topic = String(meta.topic || '').trim().replace(/[.!?]+$/u, '') || (fil ? 'paksa' : 'the lesson topic');
    return { meta, sessions: sessions.map((session) => {
      const focus = session.objectives[0];
      const activity = meta.guidedActivity || (fil
        ? `Magpares. Pumili ng dalawang halimbawa tungkol sa ${topic}. Ihambing ang mga ito at ipaliwanag ang isang pagkakatulad o pagkakaiba.`
        : `In pairs, choose two examples of ${topic}. Compare them and explain one similarity or difference.`);
      const steps = fil ? [
        activity, `Ano na ang alam natin? Magbigay ng isang halimbawa at tanong tungkol sa paksa ng aralin.`,
        `Ipakita ang isang halimbawa para sa layuning “${focus}”. Ipaliwanag ang bawat hakbang.`,
        'Subukan ang gawain gamit ang bagong halimbawa. Ipaliwanag sa kapareha ang iyong pasya.',
        'Ibahagi ang sagot at tukuyin ang ebidensiyang sumusuporta rito.',
      ] : [
        activity, `What do we already know? Collect one example and one question about today’s lesson topic.`,
        `Model an example for the objective “${focus}”. Explain the decisions as you work.`,
        'Try the task with a new example. Explain your choice to a partner.',
        'Share a response and identify the evidence that supports it.',
      ];
      const sequence = phases[meta.framework] || phases['5Es'];
      const duration = /^(\d+)\s*(?:min(?:ute)?s?|minuto)?$/i.exec(session.duration.trim());
      const minutes = duration && Number(duration[1]) >= sequence.length ? Number(duration[1]) : 0;
      const evidence = meta.guidedEvidence || (fil ? 'Mangalap ng isang indibidwal na sagot para sa bawat layunin. Itala kung anong ebidensiya ang naipakita at ano ang kailangan pang linawin.' : 'Collect one individual response for each objective. Record the evidence demonstrated and one point to revisit.');
      return { ...session, title: `${fil ? 'Sesyon' : 'Session'} ${session.number} · ${focus}`.slice(0, 175),
        intentions: [meta.competency, ...session.objectives].join('\n'),
        learningExperiences: sequence.map((step, i) => `${i + 1}. ${minutes ? Math.floor(minutes / sequence.length) + (i < minutes % sequence.length ? 1 : 0) + " min · " : ""}${steps[step]}`).join('\n'),
        assessment: `${session.assessmentType}\n${evidence}`,
        waysForward: fil ? 'Balikan ang layuning nangangailangan pa ng pagsasanay. Magbigay ng ibang halimbawa at muling suriin ang sagot.' : 'Revisit the objective that needs more practice. Work through a different example and check a fresh response.',
        resources: meta.availableTechnology || (fil ? 'Papel at pisara' : 'Paper and board'),
        differentiation: fil ? 'Magbigay ng gabay na halimbawa. Hayaang magsanay nang pares o mag-isa. Para sa karagdagang hamon, ipaliwanag kung kailan hindi angkop ang halimbawa.' : 'Offer a worked example. Allow paired or independent practice. For an extension, explain when the example no longer applies.',
        reflection: fil ? 'Pagkatapos ng aralin, itala ang ebidensiya ng pagkatuto at isang pagbabagong gagawin sa susunod.' : 'After teaching, record one piece of learning evidence and one adjustment for the next session.',
      };
    }) };
  }

  function deck(plan) {
    const meta = plan.meta;
    const slides = [];
    function add(title, layout, content, notes = [], visualBrief = '') {
      const lines = content.flatMap(value => String(value || '').split(/\n+/)).map(s => s.trim()).filter(Boolean);
      slides.push({ title, layout, body: lines.slice(0, 5).map(line => line.length > 215 ? line.slice(0, 212).replace(/\s+\S*$/, '') + '…' : line),
        speakerNotes: [...lines, ...notes.filter(Boolean)].join('\n'), visualBrief, visualKind: layout === 'steps' ? 'sequence' : 'diagram' });
    }
    add(meta.lessonTitle, 'cover', [meta.gradeLevel, meta.subject, meta.topic], [meta.competency]);
    plan.sessions.forEach((s, i) => {
      const goals = s.objectives || [];
      const visibleGoals = goals.length > 4 ? [...goals.slice(0, 3), goals.slice(3).join(' · ')] : goals;
      const activity = s.learningExperiences || s.procedure || s.intentions;
      add(s.title || `Session ${i + 1}`, 'concept', visibleGoals, [s.intentions, ...goals, activity, s.resources, s.differentiation], activity);
      add(`${i + 1} · ${s.assessmentType || 'Assessment'}`, 'check', [s.assessment, s.waysForward], [s.reflection]);
    });
    return slides;
  }
  return { lesson, deck };
})();
