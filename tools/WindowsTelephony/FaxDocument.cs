using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Imaging;
using System.Globalization;
using System.IO;
using System.IO.Compression;
using System.Runtime.InteropServices;
using System.Text;
using Encoder=System.Drawing.Imaging.Encoder;
namespace OfficeAutomation.Telephony {
 // Lossless, image-only PDF projection. The received TIFF remains the original document.
 public static class FaxDocument {
  static Bitmap Bilevel(Image image){
   if(image.Width<1||image.Width>5000||image.Height<1||image.Height>100000||(long)image.Width*image.Height>40000000)throw new InvalidDataException("fax_image_bounds_or_format");
   double dx=image.HorizontalResolution,dy=image.VerticalResolution;if(double.IsNaN(dx)||double.IsInfinity(dx)||dx<50||dx>1200)dx=200;if(double.IsNaN(dy)||double.IsInfinity(dy)||dy<50||dy>1200)dy=200;
   int height=(int)Math.Round(1728.0*image.Height/image.Width*dx/dy*196/204);if(height<1||height>20000)throw new InvalidDataException("fax_image_page_shape");
   using(var colour=new Bitmap(1728,height,PixelFormat.Format24bppRgb)){
    using(var graphics=Graphics.FromImage(colour)){graphics.Clear(Color.White);graphics.InterpolationMode=System.Drawing.Drawing2D.InterpolationMode.HighQualityBicubic;graphics.DrawImage(image,new Rectangle(0,0,1728,height));}
    var result=new Bitmap(1728,height,PixelFormat.Format1bppIndexed);result.SetResolution(204,196);
    var read=colour.LockBits(new Rectangle(0,0,1728,height),ImageLockMode.ReadOnly,PixelFormat.Format24bppRgb);BitmapData write=null;bool complete=false;
    try{
     write=result.LockBits(new Rectangle(0,0,1728,height),ImageLockMode.WriteOnly,PixelFormat.Format1bppIndexed);
     byte[] rgb=new byte[1728*3],bits=new byte[216];int[] bayer={0,8,2,10,12,4,14,6,3,11,1,9,15,7,13,5};
     for(int row=0;row<height;row++){
      Marshal.Copy(IntPtr.Add(read.Scan0,row*read.Stride),rgb,0,rgb.Length);Array.Clear(bits,0,bits.Length);
      for(int column=0;column<1728;column++){int at=column*3,luminance=rgb[at]*114+rgb[at+1]*587+rgb[at+2]*299,threshold=(bayer[(row%4)*4+column%4]*16+8)*1000;if(luminance>=threshold)bits[column/8]|=(byte)(128>>(column%8));}
      Marshal.Copy(bits,0,IntPtr.Add(write.Scan0,row*write.Stride),bits.Length);
     }
     complete=true;
    }finally{colour.UnlockBits(read);if(write!=null)result.UnlockBits(write);if(!complete)result.Dispose();}
    return result;
   }
  }
  public static int ToTiff(string[] sources,string destination){
   if(File.Exists(destination))throw new IOException("fax_destination_exists");bool created=false;Bitmap first=null;
   try{
    ImageCodecInfo codec=null;foreach(var candidate in ImageCodecInfo.GetImageEncoders())if(candidate.MimeType=="image/tiff")codec=candidate;if(codec==null)throw new InvalidOperationException("fax_tiff_encoder_missing");
    int pages=0;
    using(var output=new FileStream(destination,FileMode.CreateNew,FileAccess.Write,FileShare.None)){
     created=true;
     foreach(string source in sources){
      if(new FileInfo(source).Length>20*1024*1024)throw new InvalidDataException("fax_document_too_large");
      using(var image=Image.FromFile(source)){
       bool tiff=image.RawFormat.Guid==ImageFormat.Tiff.Guid;
       if(!tiff&&image.RawFormat.Guid!=ImageFormat.Png.Guid&&image.RawFormat.Guid!=ImageFormat.Jpeg.Guid&&image.RawFormat.Guid!=ImageFormat.Bmp.Guid)throw new InvalidDataException("fax_image_format_unsupported");
       int count=tiff?image.GetFrameCount(FrameDimension.Page):1;
       for(int page=0;page<count;page++){
        if(++pages>100)throw new InvalidDataException("fax_page_limit");if(tiff)image.SelectActiveFrame(FrameDimension.Page,page);
        Bitmap normalized=Bilevel(image);
        using(var options=new EncoderParameters(2)){
         options.Param[0]=new EncoderParameter(Encoder.SaveFlag,(long)(first==null?EncoderValue.MultiFrame:EncoderValue.FrameDimensionPage));options.Param[1]=new EncoderParameter(Encoder.Compression,(long)EncoderValue.CompressionCCITT4);
         if(first==null){first=normalized;first.Save(output,codec,options);}else{try{first.SaveAdd(normalized,options);}finally{normalized.Dispose();}}
        }
        if(output.Length>20*1024*1024)throw new InvalidDataException("fax_document_too_large");
       }
      }
     }
     if(first==null)throw new InvalidDataException("fax_document_empty");
     using(var flush=new EncoderParameters(1)){flush.Param[0]=new EncoderParameter(Encoder.SaveFlag,(long)EncoderValue.Flush);first.SaveAdd(flush);}
     first.Dispose();first=null;
    }
    return pages;
   }catch{if(first!=null){first.Dispose();first=null;}if(created&&File.Exists(destination))File.Delete(destination);throw;}finally{if(first!=null)first.Dispose();}
  }
  static void Text(Stream output,string value){byte[] bytes=Encoding.ASCII.GetBytes(value);output.Write(bytes,0,bytes.Length);}
  static byte[] Compress(byte[] bytes){
   using(var result=new MemoryStream()){
    result.WriteByte(0x78);result.WriteByte(0x9C);
    using(var compressed=new DeflateStream(result,CompressionMode.Compress,true))compressed.Write(bytes,0,bytes.Length);
    uint a=1,b=0;foreach(byte value in bytes){a=(a+value)%65521;b=(b+a)%65521;}uint checksum=(b<<16)|a;
    for(int shift=24;shift>=0;shift-=8)result.WriteByte((byte)(checksum>>shift));return result.ToArray();
   }
  }
  static string Number(double value){return value.ToString("0.###",CultureInfo.InvariantCulture);}
  public static int ToPdf(string source,string destination){
   if(new FileInfo(source).Length>20*1024*1024)throw new InvalidDataException("fax_document_too_large");
   if(File.Exists(destination))throw new IOException("fax_destination_exists");
   bool created=false;
   try{
    using(var image=(Bitmap)Image.FromFile(source)){
     if(image.RawFormat.Guid!=ImageFormat.Tiff.Guid)throw new InvalidDataException("fax_requires_tiff");
     int pages=image.GetFrameCount(FrameDimension.Page);if(pages<1||pages>100)throw new InvalidDataException("fax_page_limit");
     using(var output=new FileStream(destination,FileMode.CreateNew,FileAccess.Write,FileShare.None)){
      created=true;var offsets=new List<long>();offsets.Add(0);
      Text(output,"%PDF-1.4\n%");output.Write(new byte[]{226,227,207,211},0,4);Text(output,"\n");
      offsets.Add(output.Position);Text(output,"1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n");
      offsets.Add(output.Position);Text(output,"2 0 obj\n<< /Type /Pages /Count "+pages+" /Kids [");for(int page=0;page<pages;page++)Text(output,(3+page*3)+" 0 R ");Text(output,"] >>\nendobj\n");
      for(int page=0;page<pages;page++){
       image.SelectActiveFrame(FrameDimension.Page,page);
       int width=image.Width,height=image.Height;
       if(width<1||width>5000||height<1||height>100000||(long)width*height>40000000||image.PixelFormat!=PixelFormat.Format1bppIndexed)throw new InvalidDataException("fax_image_bounds_or_format");
       int rowBytes=(width+7)/8;byte[] pixels=new byte[rowBytes*height];
       var locked=image.LockBits(new Rectangle(0,0,width,height),ImageLockMode.ReadOnly,PixelFormat.Format1bppIndexed);
       try{for(int row=0;row<height;row++)Marshal.Copy(IntPtr.Add(locked.Scan0,row*locked.Stride),pixels,row*rowBytes,rowBytes);}finally{image.UnlockBits(locked);}
       if(image.Palette.Entries[0].GetBrightness()>0.5f)for(int index=0;index<pixels.Length;index++)pixels[index]^=255;
       byte[] compressed=Compress(pixels);double dpiX=image.HorizontalResolution,dpiY=image.VerticalResolution;
       if(double.IsNaN(dpiX)||double.IsInfinity(dpiX)||dpiX<50||dpiX>1200)dpiX=204;if(double.IsNaN(dpiY)||double.IsInfinity(dpiY)||dpiY<50||dpiY>1200)dpiY=196;
       string w=Number(width/dpiX*72),h=Number(height/dpiY*72);int pageId=3+page*3;
       offsets.Add(output.Position);Text(output,pageId+" 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 "+w+" "+h+"] /Resources << /XObject << /Im0 "+(pageId+1)+" 0 R >> >> /Contents "+(pageId+2)+" 0 R >>\nendobj\n");
       offsets.Add(output.Position);Text(output,(pageId+1)+" 0 obj\n<< /Type /XObject /Subtype /Image /Width "+width+" /Height "+height+" /ColorSpace /DeviceGray /BitsPerComponent 1 /Filter /FlateDecode /Length "+compressed.Length+" >>\nstream\n");output.Write(compressed,0,compressed.Length);Text(output,"\nendstream\nendobj\n");
       string content="q "+w+" 0 0 "+h+" 0 0 cm /Im0 Do Q\n";
       offsets.Add(output.Position);Text(output,(pageId+2)+" 0 obj\n<< /Length "+Encoding.ASCII.GetByteCount(content)+" >>\nstream\n"+content+"endstream\nendobj\n");
       if(output.Length>20*1024*1024)throw new InvalidDataException("fax_pdf_too_large");
      }
      long xref=output.Position;Text(output,"xref\n0 "+offsets.Count+"\n0000000000 65535 f \n");for(int index=1;index<offsets.Count;index++)Text(output,offsets[index].ToString("0000000000",CultureInfo.InvariantCulture)+" 00000 n \n");
      Text(output,"trailer\n<< /Size "+offsets.Count+" /Root 1 0 R >>\nstartxref\n"+xref+"\n%%EOF\n");
     }
     return pages;
    }
   }catch{if(created&&File.Exists(destination))File.Delete(destination);throw;}
  }
 }
}
