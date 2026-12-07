const { resolve } = require('path');

module.exports = () => {
    return {
        resolve: {
            alias: {
                '@pcp-client-javascript-sdk': resolve(__dirname, '..', 'node_modules', 'pcp-client-javascript-sdk')
            }
        }
    };
}
