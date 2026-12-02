'use strict';

exports.handler = async ({ Records }) => {
  for (const { body, attributes } of Records) {
    const review = JSON.parse(body);
    const { id, rating, text = '' } = review;
    if (typeof id !== 'string' || !Number.isInteger(rating) || rating < 1 || rating > 5 ||
        typeof text !== 'string') {
      throw new Error('Invalid review');
    }
    const excerpt = Array.from(text).slice(0, 20).join('');
    console.log('%s: %d/5 %s (receive=%s)', id, rating, excerpt || '[no text]', attributes.ApproximateReceiveCount);
  }
};
