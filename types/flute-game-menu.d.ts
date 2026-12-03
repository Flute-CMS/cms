/** Game menu preview in the admin (Server package): skins register into one namespace, the core mounts them. */
declare namespace FluteGameMenu {
    interface Node {
        id: string;
        type: string;
        label: string;
        label_short?: string;
        items?: Node[];
        description?: string;
        image?: string;
        disabled?: boolean;
        reason?: string;
        value?: boolean;
        price_label?: string;
        action?: { type: string; text?: string };
        icon?: string;
        icon_game?: string;
    }
    interface Renderer {
        key: string;
        perPage: number;
        tree: Node;
        art: string | null;
    }
    interface Segment {
        text: string;
        color?: string;
        cls?: string;
    }
    interface State {
        path: string[];
        page: number;
        cursor: number;
        offsets: number[];
        confirm: Node | null;
        closed: boolean;
        toggles: Record<string, boolean>;
        chat: Segment[][];
        toasts: string[];
    }
    interface Menu {
        renderer: Renderer;
        labels: Record<string, string>;
        state: State;
        screen: HTMLElement;
        icons: HTMLTemplateElement | null;
        current(): Node;
        isOn(item: Node): boolean;
        open(item: Node): void;
        back(): void;
        close(): void;
        select(item: Node): void;
        sent(item: Node): void;
        say(segments: Segment[]): void;
        render(): void;
    }
    interface Skin {
        draw(m: Menu): HTMLElement;
        /** true when the key was handled */
        key?(m: Menu, e: KeyboardEvent): boolean;
        /** what the player sees after a button: a chat line by default */
        sent?(m: Menu, text: string): void;
        denied?(m: Menu, item: Node): void;
        /** the plugin closes its menu after a button */
        closes?: boolean;
        /** runs before every draw (chat menus print themselves into chat here) */
        print?(m: Menu): void;
    }
    interface Side {
        text: string;
        tone: 'page' | 'on' | 'off' | 'price' | 'reason';
    }
    interface Option {
        node: Node | null;
        label: string;
        side: Side | null;
        disabled: boolean;
    }
    interface Entries {
        title: string;
        info: string[];
        options: Option[];
    }
    interface Util {
        entries(m: Menu): Entries;
        run(m: Menu, o: Option): void;
        el(tag: string, cls?: string, text?: string): HTMLElement;
        line(segments: Segment[], cls?: string): HTMLElement;
        wrap(text: string, width: number): string[];
        cut(s: string, max: number): string;
        items(page: Node): Node[];
        sanitize(html: string): DocumentFragment;
        chat(m: Menu, cls: string): HTMLElement;
    }
}

interface Window {
    FluteGameMenu?: { skins: Record<string, FluteGameMenu.Skin>; util?: FluteGameMenu.Util };
}
