<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Moderation\CommentSubject;
use Flute\Core\Discussion\Moderation\PendingComments;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Wire\DiscussionSurface;
use Flute\Core\Markdown\EditorController;
use Flute\Core\Markdown\EditorUploads;
use Flute\Core\Markdown\PreviewSurface;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;

class DiscussionServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            CommentableRegistry::class => \DI\autowire(),
            Reactions::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $container->get(WriteRestrictions::class)->registerScope(CommentWriter::SCOPE, 'discussion.scope');
        $container->get(ReportableRegistry::class)->register(
            CommentSubject::TYPE,
            $container->get(CommentSubject::class),
        );
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, PendingComments::class);
        $container
            ->get(TaskScheduler::class)
            ->add('core.discussion-orphans', [PendingComments::class, 'sweep'])
            ->hourly()
            ->label('discussion.pending.sweep');
        EditorUploads::references(EditorUploads::DISCUSSION, EditorUploads::foundIn('comments.body'));
        $container
            ->get(TaskScheduler::class)
            ->add('core.editor-uploads', [EditorUploads::class, 'sweep'])
            ->hourly()
            ->label('discussion.editor_uploads_sweep');

        if (is_installed() && $container->has(WireRegistry::class)) {
            // Built when a request names it: it keeps the request's own record of preloaded name decorations.
            $container->get(WireRegistry::class)->lazy(DiscussionSurface::ID, DiscussionSurface::class);
            $container->get(WireRegistry::class)->lazy(PreviewSurface::ID, PreviewSurface::class);
            router()->registerAttributeRoutesFromClass(EditorController::class);
        }
    }
}
