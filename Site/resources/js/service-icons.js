import { createIcons, ArrowUp, ArrowDown, Pencil, Eye, Ellipsis, Star, FolderOpen, FolderPlus, Clipboard,
    MapPin, Printer, RefreshCw, UserX, Trash2, X } from 'lucide';

export function renderServiceIcons(root) {
    createIcons({ root, attrs: { 'aria-hidden': 'true' },
        icons: { ArrowUp, ArrowDown, Pencil, Eye, Ellipsis, Star, FolderOpen, FolderPlus, Clipboard, MapPin, Printer, RefreshCw, UserX, Trash2, X } });
}
