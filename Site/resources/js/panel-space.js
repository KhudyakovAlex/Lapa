// Возвращаем расположение до разворота с учётом открытых и закрытых за это время панелей.
export function restoredPanelLayout(previous, current, activeId) {
    const layout = structuredClone(previous);
    const groups = [];

    function collect(node) {
        if (node.type === 'leaf') groups.push(node.data);
        else node.data.forEach(collect);
    }

    collect(layout.grid.root);
    const gridGroups = [...groups];
    for (const window of [...(layout.floatingGroups || []), ...(layout.popoutGroups || [])]) {
        if (window.grid) collect(window.grid.root);
        else if (window.data) groups.push(window.data);
    }
    for (const edge of Object.values(layout.edgeGroups || {})) {
        if (edge.group) groups.push(edge.group);
    }

    const destination = gridGroups.find(group => group.id === previous.activeGroup) || gridGroups[0] || groups[0];
    if (!destination) return current;

    const newIds = Object.keys(current.panels).filter(id => !Object.hasOwn(previous.panels, id));
    destination.views.push(...newIds);
    layout.panels = current.panels;

    for (const group of groups) {
        group.views = group.views.filter(id => Object.hasOwn(layout.panels, id));
        if (group.views.includes(activeId)) {
            group.activeView = activeId;
            layout.activeGroup = group.id;
        } else if (!group.views.includes(group.activeView)) {
            group.activeView = group.views[0];
        }
        if (group.tabGroups) {
            for (const tabs of group.tabGroups) {
                tabs.panelIds = tabs.panelIds.filter(id => group.views.includes(id));
            }
            group.tabGroups = group.tabGroups.filter(tabs => tabs.panelIds.length);
        }
    }

    function prune(node) {
        if (node.type === 'leaf') return node.data.views.length > 0;
        node.data = node.data.filter(prune);
        return node.data.length > 0;
    }

    prune(layout.grid.root);
    for (const kind of ['floatingGroups', 'popoutGroups']) {
        if (layout[kind]) {
            layout[kind] = layout[kind].filter(window => window.grid ? prune(window.grid.root) : window.data?.views.length);
        }
    }
    for (const [side, edge] of Object.entries(layout.edgeGroups || {})) {
        if (!edge.group?.views.length) delete layout.edgeGroups[side];
    }

    return layout;
}
