import 'package:flutter/material.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'page_screen.dart';
import '../api/api_client.dart';

/// The website's pages tab, on the phone: the pages you follow and own, then
/// every page to discover, with a search box and a sheet to start one.
class PagesScreen extends StatefulWidget {
  const PagesScreen({super.key});

  @override
  State<PagesScreen> createState() => _PagesScreenState();
}

class _PagesScreenState extends State<PagesScreen> {
  List<Map<String, dynamic>>? _all;
  List<Map<String, dynamic>> _mine = const [];
  String? _error;
  bool _started = false;
  String _q = '';
  final _search = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final api = AppScope.of(context).api;
    try {
      final rows = await api.pages(q: _q);
      if (!mounted) return;
      // A page you own is also a page you follow: show it once.
      final seen = <int>{};
      final mine = <Map<String, dynamic>>[];
      for (final row in [...rows.mine, ...rows.owned]) {
        final id = (row['id'] as num?)?.toInt() ?? 0;
        if (seen.add(id)) mine.add(row);
      }
      setState(() {
        _all = rows.all;
        _mine = mine;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = errorText(e));
    }
  }

  Future<void> _open(Map<String, dynamic> page) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => PageScreen(slug: '${page['slug']}', name: '${page['name']}')),
    );
    _load();
  }

  Future<void> _newPage() async {
    final t = T(AppScope.of(context).lang);
    final api = AppScope.of(context).api;
    final name = TextEditingController();
    final about = TextEditingController();
    var category = 'business';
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
              Text(t('newPage'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 14),
              TextField(
                controller: name,
                autofocus: true,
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
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          final pageName = name.text.trim();
                          if (pageName.length < 3) return;
                          setSheet(() => busy = true);
                          try {
                            final page = await api.createPage(name: pageName, category: category, about: about.text);
                            if (!ctx.mounted) return;
                            Navigator.of(ctx).pop();
                            await _open(page);
                          } catch (e) {
                            if (!ctx.mounted) return;
                            setSheet(() => busy = false);
                            ScaffoldMessenger.of(ctx).showSnackBar(SnackBar(content: Text(errorText(e))));
                          }
                        },
                  child: Text(t('create')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = T(AppScope.of(context).lang);
    return Scaffold(
      backgroundColor: Colors.transparent,
      appBar: AppBar(
        title: Text(t('pages')),
        actions: [
          IconButton(onPressed: _newPage, icon: const Icon(Icons.add_rounded), tooltip: t('newPage')),
        ],
      ),
      body: _error != null
          ? ErrorState(message: _error!, onRetry: _load)
          : _all == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(onRefresh: _load, child: _body(t)),
    );
  }

  Widget _body(T t) {
    final muted = Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.62);
    final all = _all ?? const <Map<String, dynamic>>[];

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
      children: [
        TextField(
          controller: _search,
          textInputAction: TextInputAction.search,
          decoration: InputDecoration(
            hintText: t('search'),
            prefixIcon: const Icon(Icons.search_rounded),
            border: const OutlineInputBorder(),
          ),
          onSubmitted: (v) {
            _q = v;
            setState(() => _all = null);
            _load();
          },
        ),
        if (_mine.isNotEmpty) ...[
          const SizedBox(height: 18),
          Text(t('myPages'), style: TextStyle(fontWeight: FontWeight.w800, color: muted)),
          const SizedBox(height: 8),
          ..._mine.map((row) => _tile(row)),
        ],
        const SizedBox(height: 18),
        Text(t('allPages'), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
        const SizedBox(height: 8),
        if (all.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 24),
            child: Center(child: Text(t('noPages'), style: TextStyle(color: muted))),
          )
        else
          ...all.map((row) => _tile(row)),
      ],
    );
  }

  Widget _tile(Map<String, dynamic> row) {
    final t = T(AppScope.of(context).lang);
    final cover = row['cover'] as String?;
    final about = (row['about'] as String?) ?? '';
    final followers = (row['followers_count'] as num?)?.toInt() ?? 0;
    final owner = row['owner'] is Map ? Map<String, dynamic>.from(row['owner'] as Map) : const <String, dynamic>{};

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: GlassCard(
        onTap: () => _open(row),
        padding: const EdgeInsets.all(10),
        child: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: SizedBox(
                width: 52,
                height: 52,
                child: cover == null
                    ? Container(
                        color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12),
                        child: const Icon(Icons.storefront_rounded),
                      )
                    : Image.network(cover, headers: ApiClient.imageHeaders, fit: BoxFit.cover),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${row['name']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                  if (about.isNotEmpty)
                    Text(about, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.6))),
                  Text(
                    '${owner['username'] ?? ''} · $followers ${t('followers')}',
                    style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.55)),
                  ),
                ],
              ),
            ),
            if (row['following'] == true)
              Icon(Icons.check_circle_rounded, color: Theme.of(context).colorScheme.primary),
          ],
        ),
      ),
    );
  }
}
