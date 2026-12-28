const net = require('node:net');

const listen = net.Server.prototype.listen;
const host = '127.0.0.1';

net.Server.prototype.listen = function (target, ...rest) {
  if (typeof target === 'object' && target && 'port' in target) {
    return listen.call(this, { ...target, host }, ...rest);
  }
  if (Number(target) >= 0) {
    return listen.call(this, target, host, ...(typeof rest[0] === 'string' ? rest.slice(1) : rest));
  }
  if (target === undefined || typeof target === 'function') {
    return listen.call(this, 0, host, ...[target].filter(Boolean));
  }
  return listen.call(this, target, ...rest);
};
