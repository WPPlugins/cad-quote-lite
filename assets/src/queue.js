/**
 * Runs tasks a few at a time and keeps the rest waiting their turn, in the order they were given.
 * A customer who drops twenty files would otherwise send twenty uploads at the same moment.
 *
 * @param limit How many may run at once.
 * @returns A function that takes a task, which is a function returning a promise, and returns that promise.
 */
export function aFewAtATime(limit) {
  const waiting = [];
  let running = 0;

  const startNext = () => {
    if (running < limit && waiting.length > 0) {
      running += 1;
      waiting.shift()();
    }
  };

  return (task) =>
    new Promise((resolve, reject) => {
      waiting.push(() => {
        // Called inside a promise, so that a task that throws before it returns one still gives its turn up.
        Promise.resolve().then(task).then(resolve, reject).finally(() => {
          running -= 1;
          startNext();
        });
      });
      startNext();
    });
}
