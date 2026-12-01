import axios from 'axios';

// axios sends Laravel's XSRF-TOKEN cookie back automatically, so POSTs pass CSRF checks.
window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
