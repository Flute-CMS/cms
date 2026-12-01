// @ts-check
/** Deleting the open page: who may, the confirm that says what goes, then the editor moves to the home page. */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.pageDelete) return;

    /** The document of the page this tab just deleted: an edit still queued for it is dropped quietly. */
    var goneKey = '';
    /** A delete under way: from the confirm until the editor has moved, asking again does nothing. */
    var deleting = false;

    function current() {
        return (S.boot.pages || []).find(function (/** @type {any} */ p) { return p.current; }) || null;
    }

    /** Why the open page cannot be deleted here, '' when it can. */
    function refusal() {
        var page = current();
        var can = S.boot.can || {};

        if (!page || !can.edit) return S.t('pages.errors.gone');
        if (page.home) return S.t('pages.errors.home');
        if (page.published && !can.publish) return S.t('pages.errors.delete_forbidden');

        return '';
    }

    function ask() {
        var page = current();
        var why = refusal();

        if (deleting) return;
        if (why || !page) {
            S.island.say({ text: why, tone: 'danger' });
            return;
        }
        S.dialog.ask({
            title: S.t('pages.delete_title', { name: page.name }),
            content: page.published ? S.t('pages.delete_text', { url: page.url }) : S.t('pages.delete_text_draft'),
            action: S.t('pages.delete'),
            danger: true,
        }).then(function (yes) {
            if (!yes || deleting) return;
            deleting = true;
            var busy = S.island.say({ text: S.t('pages.deleting'), busy: true, key: 'pages.delete' });

            // After the person's own edits have landed: the delete names the revision it saw.
            S.ops.idle().then(function () {
                var seen = S.store.doc('page:' + page.id);

                return S.wire.call('studio.pages', 'delete', { page: page.id, revision: seen ? seen.revision : null });
            }).then(function (answer) {
                var state = answer.events['studio:pages.state'] || {};

                if (state.status !== 'deleted') {
                    deleting = false;
                    busy.done();

                    return;
                }
                goneKey = 'page:' + page.id;
                S.pages.go('/', S.t('pages.deleted', { name: page.name }));
            });
        });
    }

    S.pageDelete = { ask: ask, refusal: refusal, gone: function (key) { return key === goneKey; } };
})(window);
