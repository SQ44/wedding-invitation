import React, {useEffect, useState} from 'react';
import {createRoot} from 'react-dom/client';
import {motion, MotionConfig, AnimatePresence} from 'framer-motion';

const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
const start = Date.parse('2027-01-02T10:30:00+02:00');
function remaining(now = Date.now()) {
  const seconds = Math.max(0, Math.floor((start - now) / 1000));
  return [Math.floor(seconds / 86400), Math.floor(seconds / 3600) % 24, Math.floor(seconds / 60) % 60, seconds % 60];
}
function Countdown() {
  const [time, setTime] = useState(() => remaining());
  useEffect(() => {
    const fallback = document.getElementById('clock');
    const heading = document.getElementById('ch');
    document.documentElement.classList.add('react-countdown');
    if (fallback) fallback.hidden = true;
    const timer = window.setInterval(() => setTime(remaining()), 1000);
    return () => { window.clearInterval(timer); document.documentElement.classList.remove('react-countdown'); if (fallback) fallback.hidden = false; };
  }, []);
  const done = time.every(n => n === 0);
  useEffect(() => { if (done) document.getElementById('ch').textContent = 'Saturday 2 January 2027: The Day Is Here'; }, [done]);
  return done ? <p className="count-today">Celebrate with us today!</p> : <div className="clock react-clock" role="timer" aria-live="off">
    {time.map((value, i) => <div className="clock-tile" key={i}><AnimatePresence mode="wait" initial={false}><motion.b key={value} initial={reduced()?false:{opacity:0,y:5}} animate={{opacity:1,y:0}} transition={{duration:0.19}}>{String(value).padStart(2,'0')}</motion.b></AnimatePresence><span>{['Days','Hours','Minutes','Seconds'][i]}</span></div>)}
  </div>;
}
function MobileMenu({nav, links}) {
  const [open, setOpen] = useState(false);
  useEffect(() => {
    nav.classList.add('menu-ready');
    const dismiss = () => setOpen(false);
    const keyboard = e => {if(e.key === 'Escape'){setOpen(false);}};
    links.addEventListener('click', dismiss); document.addEventListener('keydown', keyboard);
    return () => {links.removeEventListener('click', dismiss);document.removeEventListener('keydown',keyboard);nav.classList.remove('menu-ready');};
  }, [nav, links]);
  useEffect(() => {nav.dataset.menuOpen = String(open);}, [open, nav]);
  return <button type="button" className="menu-toggle" aria-controls={links.id} aria-expanded={open} onClick={() => setOpen(!open)}>{open ? 'Close' : 'Menu'} <span aria-hidden="true">{open ? '×' : '☰'}</span></button>;
}
function RSVPChoices({select, label, submit}) {
  const options = Array.from(select.options).filter(o => o.value !== '');
  const [choice, setChoice] = useState(select.value);
  useEffect(() => {
    select.hidden = true; label.hidden = true;
    return () => { select.hidden = false; label.hidden = false; submit.disabled = false; };
  }, [select,label,submit]);
  useEffect(() => {
    select.value = choice; submit.disabled = choice === '';
  }, [choice, select, submit]);
  return <fieldset className="rsvp-choices"><legend>Will you be attending?</legend>
    <div className="choice-grid">
      {options.map(option => <label className={'choice '+(choice === option.value ? 'selected' : '')} key={option.value}>
        <input type="radio" name="attendance-choice" value={option.value} checked={choice === option.value} onChange={() => setChoice(option.value)}/>
        <span>{option.textContent}</span><span className="choice-indicator" aria-hidden="true">{choice === option.value ? '✓' : ''}</span>
      </label>)}
    </div>
    <p className="selection-note" aria-live="polite">{choice === '' ? 'Select an option to continue.' : choice === '0' ? 'You have selected not attending.' : choice + (choice === '1' ? ' guest will attend.' : ' guests will attend.')}</p>
  </fieldset>;
}
function AdminTools({mount}) {
  const invited = Number(mount.dataset.invited) || 0;
  const segments = [
    {name:'Confirmed', count:Number(mount.dataset.confirmed)||0, color:'#294330'},
    {name:'Awaiting response', count:Number(mount.dataset.pending)||0, color:'#a8c992'},
    {name:'Not attending', count:Number(mount.dataset.declined)||0, color:'#bfc5bf'},
  ];
  const [query,setQuery] = useState('');
  const [status,setStatus] = useState('all');
  const cards = React.useMemo(() => Array.from(document.querySelectorAll('[data-invitation]')), []);
  // 'sent' and 'unsent' filter on whether the invitation was sent; the other values filter on the reply.
  const matches = card => card.querySelector('h3').textContent.toLowerCase().includes(query.trim().toLowerCase()) && (status === 'all' || (status === 'sent' ? card.dataset.sent === '1' : status === 'unsent' ? card.dataset.sent === '0' : card.dataset.state === status));
  const count = cards.filter(matches).length;
  useEffect(() => {cards.forEach(card => {card.hidden = !matches(card);});}, [query,status,cards]);
  return <section className="admin-tools"><h2>Attendance overview</h2><div className="attendance-bar" aria-hidden="true">{invited>0&&segments.map(s=><div key={s.name} style={{background:s.color,width:(s.count/invited*100)+'%'}}/>)}</div><div className="attendance-legend">{segments.map(s=><p key={s.name}><span style={{background:s.color}}/>{s.name}: <strong>{s.count}</strong></p>)}</div><div className="admin-filters"><label>Search guest names<input value={query} onChange={e=>setQuery(e.target.value)} type="search" placeholder="Search guests"/></label><label>Filter status<select value={status} onChange={e=>setStatus(e.target.value)}><option value="all">All invitations</option><option value="unsent">Not sent yet</option><option value="sent">Sent</option><option value="pending">Awaiting response</option><option value="confirmed">Attending</option><option value="declined">Declined</option><option value="revoked">Revoked</option></select></label></div><p role="status">{count} of {cards.length} invitations shown</p></section>;
}
function enhance() {
  const mount = (node, component) => {if(node) createRoot(node).render(<MotionConfig reducedMotion="user">{component}</MotionConfig>);};
  mount(document.getElementById('react-clock'), <Countdown/>);
  const nav=document.querySelector('.nav'), links=document.getElementById('invitation-links');
  if(nav&&links) mount(document.getElementById('react-menu'), <MobileMenu nav={nav} links={links}/>);
  const select=document.getElementById('attendance'), label=document.querySelector('label[for="attendance"]'), submit=select?.form?.querySelector('button[type="submit"]');
  if(select&&label&&submit&&select.options.length<=6) mount(document.getElementById('react-rsvp'),<RSVPChoices select={select} label={label} submit={submit}/>);
  const admin=document.getElementById('admin-enhancements');
  if(admin) mount(admin,<AdminTools mount={admin}/>);
}
enhance();
