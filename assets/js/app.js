/*
 * Welcome to your app's main JavaScript file!
 *
 * We recommend including the built version of this JavaScript file
 * (and its CSS file) in your base layout (base.html.twig).
 */

// any CSS you require will output into a single css file (app.css in this case)
require('../../node_modules/bootstrap/dist/css/bootstrap.min.css');
require('../css/app.css');
require('../css/theme.css');
const $ = require('jquery');
global.$ = global.jQuery = $;
require('bootstrap');
const visibleInterval = require('./classes/refresh/visibleInterval').default;

function refreshOnlineUsers() {
    $.getJSON("/get_online_user", function (data) {
        // Először reseteljük az összes user-activity elem színét
        $('.user-activity').css('background-color', 'transparent');

        // a név szóközt is tartalmazhat ("Kovács Péter"), ezért nem lehet CSS osztály/szelektor része
        $('.user-activity').filter(function () {
            return data.indexOf($(this).attr('data-user')) !== -1;
        }).css('background-color', 'green');
    });
}

$(document).ready(function () {
    // rejtett (háttérben megnyitott vagy azonnal elhagyott) lap nem jelez online-t: a heartbeat is a láthatósághoz kötött
    setTimeout(() => document.visibilityState !== 'hidden' && refreshOnlineUsers(), 1000);
    visibleInterval(refreshOnlineUsers, 20000);
});
