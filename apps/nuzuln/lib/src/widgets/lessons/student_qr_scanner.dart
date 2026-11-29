import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// ✅ م.12.5 — هل يمسح هذا الجهازُ بالكاميرا؟ — أندرويد وحده. على ويندوز يُكتب الاسمُ أو يقرأ قارئُ USB
/// رمزَ البطاقة في حقل البحث نفسه.
bool get canScanWithCamera => Platform.isAndroid;

/// نتيجةُ رمزٍ مُسح، يعرضها شريطُ الماسح.
class ScanFeedback {
  const ScanFeedback({required this.title, this.detail, this.ok = true});

  final String title;
  final String? detail;

  /// `false` لبطاقةٍ مرفوضة (ليست من المعهد، أو الموعدُ مقفل).
  final bool ok;
}

/// ✅ م.12.5 — مسحٌ متتابع لبطاقات الطلاب بكاميرا الجوال: كلُّ رمزٍ يُسلَّم إلى [onCode] ويظهر جوابُه في شريطٍ
/// أسفل الشاشة مع اهتزازٍ قصير، والرمزُ نفسُه لا يُعاد قبل ثانيتين — فيمرّ الطلابُ واحداً تلو الآخر أمام الجوال
/// دون لمسه.
class StudentQrScanner extends StatefulWidget {
  const StudentQrScanner({super.key, required this.title, required this.onCode});

  final String title;
  final Future<ScanFeedback> Function(String code) onCode;

  static Future<void> open(BuildContext context, {required String title, required Future<ScanFeedback> Function(String code) onCode}) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => StudentQrScanner(title: title, onCode: onCode)),
    );
  }

  @override
  State<StudentQrScanner> createState() => _StudentQrScannerState();
}

class _StudentQrScannerState extends State<StudentQrScanner> {
  final _controller = MobileScannerController(
    detectionSpeed: DetectionSpeed.normal,
    formats: const [BarcodeFormat.qrCode],
  );

  final Map<String, DateTime> _recent = {};
  ScanFeedback? _feedback;
  Timer? _clear;
  bool _busy = false;
  int _count = 0;

  Future<void> _detect(BarcodeCapture capture) async {
    if (_busy) {
      return;
    }

    final code = capture.barcodes.map((barcode) => barcode.rawValue).whereType<String>().firstOrNull;

    if (code == null) {
      return;
    }

    final now = DateTime.now();
    final last = _recent[code];

    if (last != null && now.difference(last) < const Duration(seconds: 2)) {
      return;
    }

    _recent[code] = now;
    _busy = true;

    try {
      final feedback = await widget.onCode(code);

      if (!mounted) {
        return;
      }

      if (feedback.ok) {
        _count++;
        await HapticFeedback.mediumImpact();
        await SystemSound.play(SystemSoundType.click);
      } else {
        await HapticFeedback.heavyImpact();
      }

      setState(() => _feedback = feedback);
      _clear?.cancel();
      _clear = Timer(const Duration(seconds: 3), () {
        if (mounted) setState(() => _feedback = null);
      });
    } finally {
      _busy = false;
    }
  }

  @override
  void dispose() {
    _clear?.cancel();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final feedback = _feedback;

    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        title: Text(widget.title, style: const TextStyle(color: Colors.white)),
        actions: [
          IconButton(
            tooltip: 'الإضاءة',
            onPressed: _controller.toggleTorch,
            icon: const Icon(Icons.flashlight_on_outlined),
          ),
          IconButton(
            tooltip: 'الكاميرا الأمامية أو الخلفية',
            onPressed: _controller.switchCamera,
            icon: const Icon(Icons.cameraswitch_outlined),
          ),
        ],
      ),
      body: Stack(
        fit: StackFit.expand,
        children: [
          MobileScanner(
            controller: _controller,
            onDetect: _detect,
            errorBuilder: (context, error) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  error.errorCode == MobileScannerErrorCode.permissionDenied
                      ? 'لم يُسمح للتطبيق باستعمال الكاميرا. اسمح به من إعدادات الجوال ثم أعد المحاولة.'
                      : 'تعذّر تشغيل الكاميرا.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white),
                ),
              ),
            ),
          ),
          // إطارُ التصويب.
          Center(
            child: Container(
              width: 240,
              height: 240,
              decoration: BoxDecoration(
                border: Border.all(color: Colors.white70, width: 3),
                borderRadius: BorderRadius.circular(20),
              ),
            ),
          ),
          Positioned(
            top: 16,
            left: 0,
            right: 0,
            child: Center(
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(20)),
                child: Text(
                  'وجّه الكاميرا إلى رمز البطاقة · سُجّل $_count',
                  style: const TextStyle(color: Colors.white),
                ),
              ),
            ),
          ),
          if (feedback != null)
            Positioned(
              left: 16,
              right: 16,
              bottom: 32,
              child: Material(
                key: const ValueKey('scan-feedback'),
                color: feedback.ok ? c.success : c.danger,
                borderRadius: BorderRadius.circular(16),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Row(
                    children: [
                      Icon(feedback.ok ? Icons.check_circle : Icons.error_outline, color: Colors.white, size: 32),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              feedback.title,
                              style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700),
                            ),
                            if (feedback.detail != null)
                              Text(feedback.detail!, style: const TextStyle(color: Colors.white)),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
