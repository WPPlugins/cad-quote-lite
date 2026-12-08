import { h } from '../dom.js';

const count = new Intl.NumberFormat();

/** Runs something that ends by sending the browser to another page, showing the reason if it cannot. */
async function leaveFor(app, request) {
  try {
    window.location.assign(await request());
  } catch (error) {
    app.notice = { kind: 'error', text: error.message };
    app.render();
  }
}

function planTile(app, plan) {
  const allowance = plan.monthlySlices === null ? 'Unlimited quotes' : `${count.format(plan.monthlySlices)} quotes a month`;
  return h(
    'div',
    { class: 'tdpq-plan' },
    h('strong', { class: 'tdpq-plan-name' }, plan.name),
    h('span', { class: 'tdpq-plan-price' }, plan.price),
    h('span', { class: 'description' }, allowance),
    plan.free
      ? h('button', { type: 'button', class: 'button', onClick: () => startFree(app) }, 'Start free')
      : h('button', {
        type: 'button',
        class: 'button button-primary',
        onClick: () => leaveFor(app, async () => (await app.call('POST', '/subscription', { plan: plan.id })).checkoutUrl),
      }, 'Subscribe'),
  );
}

/** Connects the site on the free plan, which needs no checkout, and shows the result. */
async function startFree(app) {
  try {
    await app.call('POST', '/subscription/free');
    app.server = await app.call('GET', '/state');
    await app.loadPresets();
    app.notice = { kind: 'success', text: 'This site is now connected on the free plan.' };
  } catch (error) {
    app.notice = { kind: 'error', text: error.message };
  }
  app.render();
}

/**
 * The paid plans that give more quotes a month than a shop has now.
 * @param monthlySlices The shop's allowance now, or null when it has no limit and so nothing to move up to.
 */
export function upgradesFrom(plans, monthlySlices) {
  if (monthlySlices === null) {
    return [];
  }
  return plans.filter((plan) => !plan.free && (plan.monthlySlices === null || plan.monthlySlices > monthlySlices));
}

/** The plans on offer, or why they cannot be shown. A shop already connected is shown only the plans that give it more. */
function planChoice(app, { from = null } = {}) {
  if (app.planError) {
    return h('p', { class: 'tdpq-status-bad' }, app.planError);
  }
  if (!app.plansAsked) {
    return h('p', {}, h('button', { type: 'button', class: 'button', onClick: () => {
      app.loadPlans().then(app.render);
      app.render();
    } }, 'Show the plans'), ' ', h('span', { class: 'description' }, 'This asks the hosted service, run by the plugin\'s authors, for its plans.'));
  }
  if (app.plans === null) {
    return h('p', { class: 'description' }, 'Loading plans…');
  }
  const plans = from === null ? app.plans : upgradesFrom(app.plans, from);
  return h('div', { class: 'tdpq-plans' }, plans.map((plan) => planTile(app, plan)));
}

/**
 * The hosted slicing service as the shop sees it: plans to pick from, a wait while payment is confirmed,
 * a way up from the free plan, or a link to manage billing once subscribed. Nobody has to copy a key.
 */
export function subscriptionPanel(app) {
  const { pending, hosted } = app.server.subscription;
  if (hosted && app.server.account?.billed) {
    return h('p', {}, h('button', {
      type: 'button',
      class: 'button',
      onClick: () => leaveFor(app, async () => (await app.call('POST', '/subscription/billing')).url),
    }, 'Manage billing'));
  }
  if (pending) {
    return h(
      'p',
      { class: 'tdpq-waiting', role: 'status' },
      h('span', { class: 'spinner is-active', 'aria-hidden': 'true' }),
      'Waiting for your payment to be confirmed. This page connects itself when it is. ',
      h('button', {
        type: 'button',
        class: 'button-link',
        onClick: async () => {
          await app.call('DELETE', '/subscription');
          app.server.subscription.pending = false;
          app.render();
        },
      }, 'Stop waiting'),
    );
  }
  if (hosted) {
    // A shop whose account cannot be read is offered every paid plan, as one on the free plan is.
    const { account } = app.server;
    const allowance = account && !account.problem ? account.monthlySlices : 0;
    if (allowance === null || (app.plans && upgradesFrom(app.plans, allowance).length === 0)) {
      return [];
    }
    return [
      h('p', { class: 'description' }, 'Need more quotes each month? Subscribe and this site carries on with the higher allowance straight away.'),
      planChoice(app, { from: allowance }),
    ];
  }
  return [
    h('p', { class: 'description' }, 'Start free or subscribe and this site is connected for you. There is nothing to install and no key to copy.'),
    planChoice(app),
  ];
}
