(function () {
    var doc = document.getElementById('be-document');
    var md = document.getElementById('edit-content');
    var pv = document.getElementById('be-preview');
    var toolbar = document.getElementById('be-toolbar');
    if (!doc || !md) return;
    const form = document.getElementById('blog-form');
    const newButton = document.getElementById('blog-new');
    const field = name => document.getElementById('edit-' + name);
    let lastTrigger = newButton;
    function openEditor(post, trigger) {
        lastTrigger = trigger;
        form.reset();
        // Hidden controls retain their last assigned value through form.reset().
        field('revision').value = post ? post._revision || '' : 'new';
        field('slug').value = field('slug-display').value = post?.slug || '';
        field('slug-display').readOnly = !!post;
        field('type').value = post?.type || 'blog';
        if (post) {
            for (const key of ['title', 'category', 'order', 'excerpt', 'author']) {
                field(key).value = post[key] ?? '';
            }
            field('keywords').value = Array.isArray(post.keywords) ? post.keywords.join(', ') : post.keywords || '';
            field('template').value = post.template || 'editorial';
            field('image').value = post.og_image || post.image || '';
            field('image-alt').value = post.image_alt || '';
            field('source-url').value = post.source_url || '';
            field('summary').value = post.summary || post.excerpt || '';
            field('date').value = post.published_at || '';
            field('published').value = post.published === true ? 'true' : 'false';
        }
        window.beLoadMarkdown(post?.content || '');
        form.hidden = false;
        newButton.setAttribute('aria-expanded', 'true');
        field('title').focus();
    }
    function cancelEdit() {
        form.hidden = true;
        form.reset();
        window.beLoadMarkdown('');
        newButton.setAttribute('aria-expanded', 'false');
        lastTrigger.focus();
    }
    newButton.addEventListener('click', () => form.hidden ? openEditor(null, newButton) : cancelEdit());
    document.getElementById('blog-cancel').addEventListener('click', cancelEdit);
    document.querySelectorAll('[data-edit-post]').forEach(button => {
        button.addEventListener('click', () => openEditor(JSON.parse(button.dataset.editPost), button));
    });
    document.querySelectorAll('[data-confirm-delete]').forEach(deleteForm => {
        deleteForm.addEventListener('submit', event => {
            if (!window.confirm('Delete this post?')) event.preventDefault();
        });
    });
    field('title').addEventListener('input', function () {
        if (field('slug-display').readOnly) return;
        field('slug').value = field('slug-display').value =
            this.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    });

    var mode = 'document';
    var editorialEpoch=0;

    // ---- Markdown <-> HTML -------------------------------------------------
    // Markdown is the source of truth: it is what gets saved. Document mode is a
    // view over it, so every switch converts rather than keeping a second copy.
    function esc(t){return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
    function safeUrl(url,image){
        if(!url || url.length>2048 || /[\x00-\x20\x7f\\<>"']/.test(url)||url.startsWith('//'))return false;
        if(/^https?:\/\//i.test(url)){try{var u=new URL(url);return !!u.hostname&&!u.username&&!u.password;}catch(e){return false;}}
        if(!image && /^(?:mailto:[^@\s?]+@[^@\s?]+|tel:\+?[0-9]{3,15})$/i.test(url))return true;
        return !url.includes(':')&&!(image&&url.startsWith('#'));
    }

    function mdToHtml(src) {
        var lines = String(src).replace(/\r\n/g,'\n').split('\n');
        var out = [], i = 0;
        function inline(t){
            return esc(t)
                 .replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g,function(_,alt,url){return safeUrl(url,true)?'<img src="'+url+'" alt="'+alt+'">':alt;})
                .replace(/\[([^\]]+)\]\(([^)\s]+)\)/g,function(_,label,url){return safeUrl(url,false)?'<a href="'+url+'">'+label+'</a>':label;})
                .replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>')
                .replace(/(^|[^*])\*([^*\n]+)\*/g,'$1<em>$2</em>')
                .replace(/`([^`]+)`/g,'<code>$1</code>');
        }
        while (i < lines.length) {
            var l = lines[i];
            if (/^```/.test(l)) { var buf=[]; i++; while(i<lines.length && !/^```/.test(lines[i])) buf.push(lines[i++]); i++; out.push('<pre>'+esc(buf.join('\n'))+'</pre>'); continue; }
            var h = l.match(/^(#{1,3})\s+(.*)$/);
            if (h) { var n=h[1].length; out.push('<h'+n+'>'+inline(h[2])+'</h'+n+'>'); i++; continue; }
            if (/^>\s?/.test(l)) { var q=[]; while(i<lines.length && /^>\s?/.test(lines[i])) q.push(lines[i++].replace(/^>\s?/,'')); out.push('<blockquote>'+inline(q.join(' '))+'</blockquote>'); continue; }
            if (/^\s*[-*]\s+/.test(l)) { var ul=[]; while(i<lines.length && /^\s*[-*]\s+/.test(lines[i])) ul.push('<li>'+inline(lines[i++].replace(/^\s*[-*]\s+/,''))+'</li>'); out.push('<ul>'+ul.join('')+'</ul>'); continue; }
            if (/^\s*\d+\.\s+/.test(l)) { var ol=[]; while(i<lines.length && /^\s*\d+\.\s+/.test(lines[i])) ol.push('<li>'+inline(lines[i++].replace(/^\s*\d+\.\s+/,''))+'</li>'); out.push('<ol>'+ol.join('')+'</ol>'); continue; }
            if (l.indexOf('|')>-1 && i+1<lines.length && /^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/.test(lines[i+1].trim())) {
                var cells=function(r){return r.trim().replace(/^\||\|$/g,'').split('|').map(function(c){return c.trim();});};
                var head=cells(l); i+=2; var rows=[];
                while(i<lines.length && lines[i].trim()!=='' && lines[i].indexOf('|')>-1) rows.push(cells(lines[i++]));
                var t='<table><thead><tr>'+head.map(function(c){return '<th>'+inline(c)+'</th>';}).join('')+'</tr></thead><tbody>';
                rows.forEach(function(r){ t+='<tr>'+head.map(function(_,x){return '<td>'+inline(r[x]||'')+'</td>';}).join('')+'</tr>'; });
                out.push(t+'</tbody></table>'); continue;
            }
            if (l.trim()==='') { i++; continue; }
            var para=[]; while(i<lines.length && lines[i].trim()!=='' && !/^(#{1,3}\s|>|\s*[-*]\s|\s*\d+\.\s|```)/.test(lines[i])) para.push(lines[i++]);
            out.push('<p>'+inline(para.join(' '))+'</p>');
        }
        return out.join('\n');
    }

    function htmlToMd(root) {
        function inline(node) {
            var s='';
            node.childNodes.forEach(function(c){
                if (c.nodeType===3) { s+=c.nodeValue; return; }
                var tag=c.nodeName.toLowerCase();
                if (tag==='strong'||tag==='b') s+='**'+inline(c)+'**';
                else if (tag==='em'||tag==='i') s+='*'+inline(c)+'*';
                else if (tag==='code') s+='`'+c.textContent+'`';
                else if (tag==='a') s+='['+inline(c)+']('+(c.getAttribute('href')||'')+')';
                else if (tag==='img') s+='!['+(c.getAttribute('alt')||'')+']('+(c.getAttribute('src')||'')+')';
                else if (tag==='br') s+='\n';
                else s+=inline(c);
            });
            return s;
        }
        // Renders one node, rather than its children. inline() walks childNodes, so a
        // node that carries everything in its attributes and has no children — an <img>
        // is the case that bit us — converted to an empty string and vanished on the
        // next mode switch. That is why an image picked from the media library
        // disappeared as soon as Preview was opened.
        function one(node) {
            if (node.nodeType===3) return node.nodeValue;
            var t = node.nodeName.toLowerCase();
            if (t==='img') return '!['+(node.getAttribute('alt')||'')+']('+(node.getAttribute('src')||'')+')';
            if (t==='br') return '\n';
            var wrap = document.createElement('div');
            wrap.appendChild(node.cloneNode(true));
            return inline(wrap);
        }
        var VOIDISH = /^(img|br|hr|input)$/;

        var out=[];
        root.childNodes.forEach(function(n){
            if (n.nodeType===3) { var t=n.nodeValue.trim(); if(t) out.push(t); return; }
            var tag=n.nodeName.toLowerCase();
            if (VOIDISH.test(tag)) { var v=one(n).trim(); if(v){out.push(v);out.push('');} return; }
            if (/^h[1-3]$/.test(tag)) out.push('#'.repeat(+tag[1])+' '+inline(n).trim());
            else if (tag==='blockquote') out.push('> '+inline(n).trim());
            else if (tag==='pre') out.push('```\n'+n.textContent.replace(/\n$/,'')+'\n```');
            else if (tag==='ul') n.querySelectorAll(':scope > li').forEach(function(li){ out.push('- '+inline(li).trim()); });
            else if (tag==='ol') n.querySelectorAll(':scope > li').forEach(function(li,x){ out.push((x+1)+'. '+inline(li).trim()); });
            else if (tag==='table') {
                var hs=[].map.call(n.querySelectorAll('thead th'), function(th){return inline(th).trim();});
                if (!hs.length) hs=[].map.call(n.querySelectorAll('tr:first-child td,tr:first-child th'), function(td){return inline(td).trim();});
                if (hs.length) {
                    out.push('| '+hs.join(' | ')+' |');
                    out.push('|'+hs.map(function(){return '---';}).join('|')+'|');
                    n.querySelectorAll('tbody tr').forEach(function(tr){
                        out.push('| '+[].map.call(tr.children,function(td){return inline(td).trim();}).join(' | ')+' |');
                    });
                }
            }
            else if (tag==='hr') out.push('---');
            else { var t2=inline(n).trim(); if(t2) out.push(t2); }
            out.push('');
        });
        return out.join('\n').replace(/\n{3,}/g,'\n\n').trim();
    }

    // ---- mode switching ----------------------------------------------------
    // Document rendering is lossy for some valid Markdown, including nested lists.
    // Keep the exact original source until the author edits the rendered document.
    let seededDocument;
    function seedDocument() {
        doc.innerHTML = mdToHtml(md.value);
        seededDocument = doc.innerHTML;
    }
    function sync(from) {
        if (from === 'document') {
            if (doc.innerHTML === seededDocument) return;
            var converted = htmlToMd(doc);
            // Never let an empty document surface blank out Markdown that already has
            // content. If the two disagree this way it means the document view was not
            // seeded, and Markdown is the source of truth.
            if (converted.trim() === '' && md.value.trim() !== '') { seedDocument(); return; }
            md.value = converted;
            seededDocument = doc.innerHTML;
        } else if (from === 'markdown') {
            seedDocument();
        }
    }
    function setMode(next) {
        if (next === mode) return;
        sync(mode);                       // never lose content on switch
        mode = next;
        doc.hidden = next !== 'document';
        md.hidden  = next !== 'markdown';
        pv.hidden  = next !== 'preview';
        toolbar.style.display = next === 'document' ? '' : 'none';
        if (next === 'document') seedDocument();
        if (next === 'preview') pv.innerHTML = mdToHtml(md.value);
        tabs.forEach(function(t) {
            const active = t.dataset.mode === next;
            t.classList.toggle('is-active', active);
            t.setAttribute('aria-selected', String(active));
            t.tabIndex = active ? 0 : -1;
        });
    }
    const tabs = [...document.querySelectorAll('.be-tab')];
    tabs.forEach(function(tab, index) {
        tab.addEventListener('click', () => setMode(tab.dataset.mode));
        tab.addEventListener('keydown', event => {
            const next = {ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length,
                Home: 0, End: tabs.length - 1}[event.key];
            if (!Number.isInteger(next) || event.altKey || event.ctrlKey || event.metaKey) return;
            event.preventDefault();
            setMode(tabs[next].dataset.mode);
            tabs[next].focus();
        });
    });

    // Markdown is what gets posted, so convert before the form submits.
    document.getElementById('blog-form').addEventListener('submit', function(){ sync(mode); });

    // ---- toolbar -----------------------------------------------------------
    toolbar.addEventListener('click', function(e){
        var b = e.target.closest('button[data-cmd]');
        if (!b) return;
        e.preventDefault(); doc.focus();
        document.execCommand(b.dataset.cmd, false, b.dataset.arg || null);
    });
    document.getElementById('be-block').addEventListener('change', function(){
        doc.focus(); document.execCommand('formatBlock', false, this.value);
    });
    document.getElementById('be-link').addEventListener('click', function(){
        var u = prompt('Link URL'); if (safeUrl(u,false)) { doc.focus(); document.execCommand('createLink', false, u); }
    });
    document.getElementById('be-table').addEventListener('click', function(){
        doc.focus();
        document.execCommand('insertHTML', false,
          '<table><thead><tr><th>Heading</th><th>Heading</th></tr></thead><tbody><tr><td>Cell</td><td>Cell</td></tr></tbody></table><p><br></p>');
    });
    function insertImage(path) {
        if(!safeUrl(path,true))return;
        if (mode === 'markdown') { md.value += '\n\n![](' + path + ')\n'; }
        else { setMode('document'); doc.focus(); document.execCommand('insertHTML', false, '<img src="'+esc(path)+'" alt="">'); }
        var f = document.getElementById('edit-image');
        if (f && !f.value) f.value = path;
    }
    document.getElementById('be-image').addEventListener('click', function(){
        var lib = document.getElementById('be-library'); if (lib) lib.hidden = false;
        var u = prompt('Image path or URL (or pick one from the library below)');
        if (u) insertImage(u);
    });
    document.getElementById('be-pick').addEventListener('click', function(){
        var lib = document.getElementById('be-library'); lib.hidden = !lib.hidden;
    });
    document.querySelectorAll('.be-media__item').forEach(function(b){
        b.addEventListener('click', function(){ insertImage(b.dataset.path); });
    });
    document.getElementById('be-upload').addEventListener('change', async function(){
        var file = this.files && this.files[0]; if (!file) return;
        var fd = new FormData();
        fd.append('media_files[]', file);
        fd.append('context', 'blog');
        fd.append('_csrf', document.querySelector('input[name="_csrf"]').value);
        try {
            var r = await fetch('/admin/media/upload', {method:'POST', body:fd, credentials:'same-origin'});
            var d = await r.json().catch(function(){return {};});
            var path = (d.files && d.files[0] && (d.files[0].url || d.files[0].path)) || d.url || '';
            if (path) { insertImage(path); showToast && showToast('Image uploaded.','success'); }
            else showToast && showToast('Upload finished but no path was returned.','error');
        } catch (err) { showToast && showToast('Upload failed.','error'); }
    });

    window.beEditorial={
        snapshot:function(){
            if(document.getElementById('blog-form').hidden)return null;
            sync(mode);
            return {epoch:editorialEpoch,slug:document.getElementById('edit-slug').value,
                title:document.getElementById('edit-title').value,content:md.value,
                template:document.getElementById('edit-template').value,sourceUrl:document.getElementById('edit-source-url').value};
        },
        apply:function(field,value){
            if(field==='title')document.getElementById('edit-title').value=value;
            else {
                md.value=value;
                seedDocument();
                if(mode==='preview')pv.innerHTML=mdToHtml(value);
            }
        }
    };

    // Seed document mode when an existing post is loaded into the form.
    window.beLoadMarkdown = function (markdown) {
        editorialEpoch++;
        if(window.beEditorial.onReset)window.beEditorial.onReset();
        md.value = markdown || '';
        seedDocument();
        if (mode === 'preview') pv.innerHTML = doc.innerHTML;
    };
    seedDocument();
})();
