/**
 * The `javascript:` address a browser bookmark runs to open the save window for the page it is clicked on.
 */
export function bookmarkletCode(saveUrl: string): string {
    return `javascript:(function(){window.open(${JSON.stringify(saveUrl)}+'&url='+encodeURIComponent(location.href)+'&title='+encodeURIComponent(document.title),'myreader-save','width=440,height=320');})();`;
}
