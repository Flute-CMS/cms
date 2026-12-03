'use strict';
// The wire client in page order (ui::partials.flute-ui-scripts): the chunks, then the entry point.
module.exports = ['flute-ui-base', 'flute-ui-managers', 'flute-ui-forms', 'flute-ui-wire', 'flute-ui-htmx', 'flute-ui']
    .map((name) => 'app/Core/Template/Resources/js/' + name + '.js');
