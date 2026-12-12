import 'package:flutter/material.dart';
import 'package:share_plus/share_plus.dart';
import 'package:image_picker/image_picker.dart';

import '../app_state.dart';
import '../strings.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';
import '../api/api_client.dart';

/// One page: its cover, who runs it, a follow button, and its posts.
class PageScreen extends StatefulWidget {
  const PageScreen({super.key, required this.slug, this.name = ''});

  final String slug;
  final String name;

  @override
  State<PageScreen> createState() => _PageScreenState();
}

class _PageScreenState extends State<PageScreen> {
  Map<String, dynamic>? _page;
  String? _error;
  bool _busy = false;
  bool _started = false;
  final _listKey = GlobalKey<PostListViewState>();
  final _composer = TextEditingController();
  bool _posting = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final page = await api.pageInfo(widget.slug);
      if (!mounted) return;
      setState(() {
        _page = page;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  @override
  void dispose() {
    _composer.dispose();
    super.dispose();
  }

  /// The page's owner writes a post from the phone; it shows up at the top.
  Future<void> _post() async {
    final body = _composer.text.trim();
    if (body.isEmpty) return;
    final api = AppScope.of(context).api;
    setState(() => _posting = true);
    try {
      await api.postToPage(widget.slug, body);
      if (!mounted) return;
      _composer.clear();
      _listKey.currentState?.reload();
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('تم النشر ✅')));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  /// The owner edits the page from the phone: name, category, about.
  Future<void> _editPage() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final page = _page ?? const <String, dynamic>{};
    final name = TextEditingController(text: '${page['name'] ?? ''}');
    final about = TextEditingController(text: '${page['about'] ?? ''}');
    var category = '${page['category'] ?? 'business'}';
    final canSetVisibility = page['can_set_visibility'] == true;
    var openToAnyone = page['guest_view'] == true;
    var busy = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Padding(
          padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(t('edit'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 12),
              InkWell(
                onTap: busy
                    ? null
                    : () async {
                        final picked = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 88, maxWidth: 2000);
                        if (picked == null) return;
                        setSheet(() => busy = true);
                        try {
                          final updated = await api.uploadPageCover(widget.slug, picked.path);
                          if (!ctx.mounted) return;
                          setSheet(() => busy = false);
                          setState(() => _page = updated);
                          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('changeCover'))));
                        } catch (e) {
                          if (!ctx.mounted) return;
                          setSheet(() => busy = false);
                          ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                        }
                      },
                child: Container(
                  height: 90,
                  width: double.infinity,
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(14),
                    color: Theme.of(ctx).colorScheme.primary.withValues(alpha: 0.10),
                    image: (page['cover'] as String?) == null
                        ? null
                        : DecorationImage(image: NetworkImage('${page['cover']}'), fit: BoxFit.cover),
                  ),
                  child: Center(
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.45), borderRadius: BorderRadius.circular(999)),
                      child: Text(t('changeCover'), style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: name,
                decoration: InputDecoration(labelText: t('pageName'), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: category,
                decoration: InputDecoration(labelText: t('pageCategory'), border: const OutlineInputBorder()),
                items: const ['business', 'brand', 'public_figure', 'community', 'education', 'general']
                    .map((c) => DropdownMenuItem(value: c, child: Text(c)))
                    .toList(),
                onChanged: (v) => setSheet(() => category = v ?? 'business'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: about,
                maxLines: 3,
                decoration: InputDecoration(labelText: t('pageAbout'), border: const OutlineInputBorder()),
              ),
              if (canSetVisibility)
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  value: openToAnyone,
                  onChanged: (v) => setSheet(() => openToAnyone = v),
                  title: Text(t('openToAnyone')),
                  subtitle: Text(t('openToAnyoneHint'), style: const TextStyle(fontSize: 12)),
                  secondary: Icon(openToAnyone ? Icons.public_rounded : Icons.group_rounded),
                ),
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          final newName = name.text.trim();
                          if (newName.length < 3) return;
                          setSheet(() => busy = true);
                          try {
                            final updated = await api.updatePage(widget.slug, name: newName, category: category, about: about.text, guestView: canSetVisibility ? openToAnyone : null);
                            if (!ctx.mounted) return;
                            Navigator.of(ctx).pop();
                            setState(() => _page = updated);
                          } catch (e) {
                            if (!ctx.mounted) return;
                            setSheet(() => busy = false);
                            ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                          }
                        },
                  child: Text(t('save')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Deleting takes the page and its posts with it, so it asks first.
  Future<void> _deletePage() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final sure = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t('delete')),
        content: Text(t('deletePageSure')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t('cancel'))),
          FilledButton(onPressed: () => Navigator.of(ctx).pop(true), child: Text(t('delete'))),
        ],
      ),
    );
    if (sure != true) return;
    try {
      await api.deletePage(widget.slug);
      if (!mounted) return;
      Navigator.of(context).pop();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    }
  }

  Future<void> _toggleFollow() async {
    final api = AppScope.of(context).api;
    setState(() => _busy = true);
    try {
      final following = await api.togglePageFollow(widget.slug);
      if (!mounted) return;
      setState(() {
        _page = {
          ...?_page,
          'following': following,
          'followers_count': ((_page?['followers_count'] as num?)?.toInt() ?? 0) + (following ? 1 : -1),
        };
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorText(e))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    final name = (_page?['name'] as String?) ?? widget.name;
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(name.isEmpty ? t('pages') : name),
        actions: [
          IconButton(
            icon: const Icon(Icons.share_rounded),
            tooltip: t('sharePage'),
            onPressed: () => Share.share('${AppScope.of(context).api.webBase}/pages/${widget.slug}', subject: name),
          ),
          if (_page?['mine'] == true)
            PopupMenuButton<String>(
              onSelected: (v) => v == 'edit' ? _editPage() : _deletePage(),
              itemBuilder: (ctx) => [
                PopupMenuItem(value: 'edit', child: Row(children: [const Icon(Icons.edit_rounded, size: 18), const SizedBox(width: 8), Text(t('edit'))])),
                PopupMenuItem(value: 'delete', child: Row(children: [const Icon(Icons.delete_outline_rounded, size: 18), const SizedBox(width: 8), Text(t('delete'))])),
              ],
            ),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _page == null
              ? const Center(child: CircularProgressIndicator())
              : PostListView(
                  key: _listKey,
                  header: _header(t),
                  emptyIcon: Icons.storefront_rounded,
                  load: (page) => AppScope.of(context).api.pagePosts(widget.slug, page: page),
                ),
    );
  }

  Widget _header(T t) {
    final page = _page ?? const <String, dynamic>{};
    final cover = page['cover'] as String?;
    final about = (page['about'] as String?) ?? '';
    final category = (page['category'] as String?) ?? '';
    final followers = (page['followers_count'] as num?)?.toInt() ?? 0;
    final following = page['following'] == true;
    final mine = page['mine'] == true;
    final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.62);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: SizedBox(
            height: 140,
            width: double.infinity,
            child: cover == null
                ? Container(color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12))
                : Image.network(cover, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
          ),
        ),
        const SizedBox(height: 12),
        Text('${page['name'] ?? ''}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        Text('$category · $followers ${t('followers')}', style: TextStyle(fontSize: 12, color: muted)),
        if (about.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(about),
        ],
        const SizedBox(height: 12),
        if (!mine)
          SizedBox(
            width: double.infinity,
            child: following
                ? OutlinedButton.icon(
                    onPressed: _busy ? null : _toggleFollow,
                    icon: const Icon(Icons.check_rounded),
                    label: Text(t('following')),
                  )
                : FilledButton.icon(
                    onPressed: _busy ? null : _toggleFollow,
                    icon: const Icon(Icons.add_rounded),
                    label: Text(t('follow')),
                  ),
          ),
        if (mine) ...[
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _composer,
                  minLines: 1,
                  maxLines: 4,
                  decoration: InputDecoration(
                    hintText: 'اكتب بوست للصفحة...',
                    border: const OutlineInputBorder(),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(
                onPressed: _posting ? null : _post,
                icon: const Icon(Icons.send_rounded),
              ),
            ],
          ),
        ],
        const SizedBox(height: 16),
        Divider(color: Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.12)),
        const SizedBox(height: 6),
      ],
    );
  }
}
